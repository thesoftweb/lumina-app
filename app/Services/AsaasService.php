<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Services\Asaas\PaymentSynchronizer;
use App\Services\Asaas\SyncResult;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use RuntimeException;

class AsaasService
{
    private ?string $apiKey;
    private string $baseUrl;

    public function __construct()
    {
        $this->apiKey = config('asaas.api_key') ?: '';
        $environment = config('asaas.environment', 'sandbox');

        $endpoints = config('asaas.endpoints', [
            'sandbox' => 'https://sandbox.asaas.com/api/v3',
            'production' => 'https://api.asaas.com/api/v3',
        ]);

        $this->baseUrl = $endpoints[$environment] ?? 'https://sandbox.asaas.com/api/v3';
    }

    /**
     * Criar ou sincronizar cliente no Asaas
     *
     * @param Customer $customer
     * @return array|null
     */
    public function createOrUpdateCustomer(Customer $customer): ?array
    {
        try {
            // Se já existe ID Asaas, atualizar
            if ($customer->asaas_customer_id) {
                return $this->updateCustomer($customer);
            }

            // Procurar cliente existente por CPF no Asaas
            if ($customer->document) {
                $existingCustomer = $this->findCustomerByCpf($customer->document);
                if ($existingCustomer) {
                    $customer->update([
                        'asaas_customer_id' => $existingCustomer['id'],
                        'asaas_sync_status' => 'synced',
                        'asaas_synced_at' => now(),
                    ]);
                    Log::info("Asaas customer found for customer {$customer->id}: {$existingCustomer['id']} (CPF match)");
                    return $existingCustomer;
                }
            }

            // Caso contrário, criar novo
            $payload = $this->buildCustomerPayload($customer);

            $response = $this->sendCustomer('post', "{$this->baseUrl}/customers", $payload);

            if ($response->failed()) {
                // O Asaas manda o motivo em errors[].description
                $error = $response->json('errors.0.description') ?? $response->json('errors.0.detail') ?? $response->json('message') ?? 'Unknown error';
                Log::error("Asaas API error creating customer {$customer->id}: {$error}", $response->json() ?? []);

                $customer->update([
                    'asaas_sync_status' => 'failed',
                    'asaas_sync_error' => $error,
                    'asaas_synced_at' => now(),
                ]);

                return null;
            }

            $data = $response->json();

            if (isset($data['id'])) {
                $customer->update([
                    'asaas_customer_id' => $data['id'],
                    'asaas_sync_status' => 'synced',
                    'asaas_sync_error' => null,
                    'asaas_synced_at' => now(),
                ]);
                Log::info("Asaas customer created for customer {$customer->id}: {$data['id']}");
                return $data;
            }

            Log::warning("Asaas response without ID for customer {$customer->id}", $data ?? []);

            $customer->update([
                'asaas_sync_status' => 'failed',
                'asaas_sync_error' => 'Resposta da API sem ID',
                'asaas_synced_at' => now(),
            ]);

            return null;
        } catch (\Exception $e) {
            Log::error("Asaas error creating customer {$customer->id}: " . $e->getMessage(), [
                'code' => $e->getCode(),
            ]);

            $customer->update([
                'asaas_sync_status' => 'failed',
                'asaas_sync_error' => $e->getMessage(),
                'asaas_synced_at' => now(),
            ]);

            return null;
        }
    }

    /**
     * Procurar cliente no Asaas por CPF/CNPJ
     *
     * @param string $cpfCnpj
     * @return array|null
     */
    private function findCustomerByCpf(string $cpfCnpj): ?array
    {
        try {
            $cleanDocument = $this->cleanDocument($cpfCnpj);

            $response = Http::withHeaders($this->getHeaders())
                ->timeout(config('asaas.timeout', 30))
                ->connectTimeout(config('asaas.connect_timeout', 10))
                ->get("{$this->baseUrl}/customers", [
                    'cpfCnpj' => $cleanDocument,
                    'limit' => 1,
                ]);

            if ($response->failed()) {
                Log::warning("Asaas error searching customer by CPF {$cleanDocument}", $response->json() ?? []);
                return null;
            }

            $data = $response->json();
            $customers = $data['data'] ?? [];

            if (!empty($customers)) {
                Log::debug("Asaas customer found by CPF {$cleanDocument}: {$customers[0]['id']}");
                return $customers[0];
            }

            return null;
        } catch (\Exception $e) {
            Log::error("Asaas error finding customer by CPF: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Atualizar cliente no Asaas
     *
     * @param Customer $customer
     * @return array|null
     */
    private function updateCustomer(Customer $customer): ?array
    {
        try {
            $payload = $this->buildCustomerPayload($customer);

            $response = $this->sendCustomer('put', "{$this->baseUrl}/customers/{$customer->asaas_customer_id}", $payload);

            if ($response->failed()) {
                Log::error("Asaas error updating customer {$customer->asaas_customer_id}: " . $response->json('message'), $response->json() ?? []);
                return null;
            }

            $data = $response->json();
            Log::info("Asaas customer updated: {$customer->asaas_customer_id}");
            return $data;
        } catch (\Exception $e) {
            Log::error("Asaas error updating customer {$customer->asaas_customer_id}: " . $e->getMessage(), [
                'code' => $e->getCode(),
            ]);
            return null;
        }
    }

    /**
     * Criar cobrança no Asaas
     *
     * @param Invoice $invoice
     * @return array|null
     */
    public function createCharge(Invoice $invoice): ?array
    {
        try {
            // Garantir que cliente existe no Asaas
            if (!$invoice->customer->asaas_customer_id) {
                $this->createOrUpdateCustomer($invoice->customer);
            }

            $payload = $this->buildChargePayload($invoice);

            Log::info("Criando cobrança no Asaas para fatura {$invoice->id}", [
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'amount' => $invoice->amount,
                'reference' => $invoice->reference,
            ]);

            $response = Http::withHeaders($this->getHeaders())
                ->timeout(config('asaas.timeout', 30))
                ->connectTimeout(config('asaas.connect_timeout', 10))
                ->post("{$this->baseUrl}/payments", $payload);

            if ($response->failed()) {
                $error = $response->json('message') ?? 'Unknown error';
                Log::error("Asaas error creating charge for invoice {$invoice->id}: {$error}", $response->json() ?? []);
                return null;
            }

            $data = $response->json();

            Log::info("Resposta completa do Asaas ao criar cobrança", [
                'invoice_id' => $invoice->id,
                'asaas_response' => $data,
            ]);

            if (isset($data['id'])) {
                // Extrair link e QR code da resposta
                $invoiceLink = $data['invoiceUrl'] ?? null;
                $pixQrCode = $data['pixQrCode']['qrCode'] ?? null;
                $pixUrl = $data['pixQrCode']['url'] ?? null;

                Log::info("Links extraídos do Asaas", [
                    'invoice_id' => $invoice->id,
                    'asaas_id' => $data['id'],
                    'invoice_link' => $invoiceLink,
                    'pix_qr_code_exists' => !empty($pixQrCode),
                    'pix_url' => $pixUrl,
                ]);

                $invoice->update([
                    'asaas_invoice_id' => $data['id'],
                    'asaas_sync_status' => 'pending',
                    'invoice_link' => $invoiceLink,
                    'invoice_qrcode' => $pixQrCode, // Salvar QR code PIX
                    'asaas_due_date' => self::differentDueDate($invoice, $data),
                ]);

                Log::info("Cobrança criada com sucesso no Asaas", [
                    'invoice_id' => $invoice->id,
                    'asaas_invoice_id' => $data['id'],
                    'invoice_link_saved' => !empty($invoiceLink),
                    'qrcode_saved' => !empty($pixQrCode),
                ]);

                return $data;
            }

            Log::warning("Resposta do Asaas sem ID de cobrança", [
                'invoice_id' => $invoice->id,
                'response' => $data,
            ]);

            return null;
        } catch (\Exception $e) {
            Log::error("Asaas error creating charge for invoice {$invoice->id}: " . $e->getMessage(), [
                'code' => $e->getCode(),
                'exception' => get_class($e),
                'trace' => $e->getTraceAsString(),
            ]);
            return null;
        }
    }

    /**
     * Obter QR Code PIX do Asaas
     *
     * @param Invoice $invoice
     * @return array|null
     */
    public function getPixQrCode(Invoice $invoice): ?array
    {
        try {
            if (!$invoice->asaas_invoice_id) {
                Log::warning("Invoice {$invoice->id} doesn't have asaas_invoice_id");
                return null;
            }

            // $paymentId = preg_replace('/^pay_/', '', $invoice->asaas_invoice_id);

            Log::info("Consultando QR Code PIX no Asaas", [
                'invoice_id' => $invoice->id,
                'payment_id' => $invoice->asaas_invoice_id,
            ]);

            $response = Http::withHeaders($this->getHeaders())
                ->timeout(config('asaas.timeout', 30))
                ->connectTimeout(config('asaas.connect_timeout', 10))
                ->get("{$this->baseUrl}/payments/{$invoice->asaas_invoice_id}/pixQrCode");

            if ($response->failed()) {
                $error = $response->json('message') ?? 'Unknown error';
                Log::error("Asaas error getting PIX QR Code for invoice {$invoice->id}: {$error}", $response->json() ?? []);
                return null;
            }

            $data = $response->json();

            Log::info("QR Code PIX obtido com sucesso", [
                'invoice_id' => $invoice->id,
                'has_encoded_image' => !empty($data['encodedImage'] ?? null),
                'has_payload' => !empty($data['payload'] ?? null),
                'expiration_date' => $data['expirationDate'] ?? null,
            ]);

            return [
                'encodedImage' => $data['encodedImage'] ?? null,
                'payload' => $data['payload'] ?? null,
                'expirationDate' => $data['expirationDate'] ?? null,
                'description' => $data['description'] ?? $invoice->description ?? 'Pagamento',
            ];
        } catch (\Exception $e) {
            Log::error("Asaas error getting PIX QR Code for invoice {$invoice->id}: " . $e->getMessage(), [
                'code' => $e->getCode(),
                'exception' => get_class($e),
            ]);
            return null;
        }
    }

    /**
     * Obter detalhes do pagamento no Asaas
     *
     * @param Invoice $invoice
     * @return array|null
     */
    public function getPayment(Invoice $invoice): ?array
    {
        if (!$invoice->asaas_invoice_id) {
            return null;
        }

        return $this->findPayment($invoice->asaas_invoice_id);
    }

    /**
     * Cobrança do Asaas pelo id (GET /payments/{id}); null se a consulta falhar.
     */
    public function findPayment(string $asaasPaymentId): ?array
    {
        try {
            $response = Http::withHeaders($this->getHeaders())
                ->timeout(config('asaas.timeout', 30))
                ->connectTimeout(config('asaas.connect_timeout', 10))
                ->get("{$this->baseUrl}/payments/".rawurlencode($asaasPaymentId));

            if ($response->failed()) {
                Log::error("Asaas error fetching payment {$asaasPaymentId}: " . $response->json('message'), $response->json() ?? []);
                return null;
            }

            return $response->json();
        } catch (\Exception $e) {
            Log::error("Asaas error fetching payment {$asaasPaymentId}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Sincronizar status de pagamento do Asaas
     *
     * @param Invoice $invoice
     * @return bool
     */
    public function syncPaymentStatus(Invoice $invoice): bool
    {
        return $this->syncPayment($invoice)?->recognized() ?? false;
    }

    /**
     * Busca a cobrança da fatura no Asaas e aplica a situação dela (ver PaymentSynchronizer).
     * Devolve null se a cobrança não pôde ser consultada.
     */
    public function syncPayment(Invoice $invoice, bool $dryRun = false): ?SyncResult
    {
        try {
            $paymentData = $this->getPayment($invoice);

            if (! $paymentData || ($paymentData['id'] ?? null) !== $invoice->asaas_invoice_id) {
                return null;
            }

            return app(PaymentSynchronizer::class)->apply($invoice, $paymentData, $dryRun);
        } catch (\Exception $e) {
            Log::error("Asaas error syncing payment for invoice {$invoice->id}: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Todas as cobranças do Asaas que atendem aos filtros, página a página (limit 100, offset) até
     * hasMore=false. Filtros aceitos pela API: status, customer, externalReference, billingType,
     * paymentDate[ge]/[le], dateCreated[ge]/[le], dueDate[ge]/[le].
     *
     * @param  array<string, scalar>  $filters
     * @return LazyCollection<int, array<string, mixed>>
     *
     * @throws RuntimeException se alguma página falhar (melhor parar do que conciliar pela metade)
     */
    public function paginatePayments(array $filters = [], int $pageSize = 100): LazyCollection
    {
        $pageSize = max(1, min(100, $pageSize));

        return LazyCollection::make(function () use ($filters, $pageSize) {
            $offset = 0;

            do {
                $response = Http::withHeaders($this->getHeaders())
                    ->timeout(config('asaas.timeout', 30))
                    ->connectTimeout(config('asaas.connect_timeout', 10))
                    ->get("{$this->baseUrl}/payments", [...$filters, 'offset' => $offset, 'limit' => $pageSize]);

                if ($response->failed()) {
                    $error = $response->json('errors.0.description') ?? $response->json('message') ?? "HTTP {$response->status()}";

                    throw new RuntimeException("Falha ao listar cobranças do Asaas (offset {$offset}): {$error}");
                }

                $page = $response->json('data') ?? [];

                foreach ($page as $payment) {
                    yield $payment;
                }

                $offset += $pageSize;
            } while ($response->json('hasMore') === true && $page !== []);
        });
    }

    /**
     * Listar cobranças/pagamentos do Asaas
     *
     * @param Customer|null $customer
     * @param int $limit
     * @return array|null
     */
    public function listPayments(?Customer $customer = null, int $limit = 100): ?array
    {
        try {
            $query = ['limit' => $limit];

            if ($customer && $customer->asaas_customer_id) {
                $query['customer'] = $customer->asaas_customer_id;
            }

            $response = Http::withHeaders($this->getHeaders())
                ->timeout(config('asaas.timeout', 30))
                ->connectTimeout(config('asaas.connect_timeout', 10))
                ->get("{$this->baseUrl}/payments", $query);

            if ($response->failed()) {
                Log::error("Asaas error listing payments: " . $response->json('message'), $response->json() ?? []);
                return null;
            }

            $data = $response->json();
            return $data['data'] ?? [];
        } catch (\Exception $e) {
            Log::error("Asaas error listing payments: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Cancelar cobrança no Asaas
     *
     * @param Invoice $invoice
     * @return bool
     */
    public function cancelCharge(Invoice $invoice): bool
    {
        try {
            if (!$invoice->asaas_invoice_id) {
                return false;
            }

            $response = Http::withHeaders($this->getHeaders())
                ->timeout(config('asaas.timeout', 30))
                ->connectTimeout(config('asaas.connect_timeout', 10))
                ->delete("{$this->baseUrl}/payments/{$invoice->asaas_invoice_id}");

            if ($response->failed()) {
                Log::error("Asaas error canceling charge {$invoice->asaas_invoice_id}: " . $response->json('message'), $response->json() ?? []);
                return false;
            }

            $data = $response->json();

            if ($data['deleted'] ?? false) {
                $invoice->update([
                    'status' => 'canceled',
                    'asaas_sync_status' => 'canceled',
                ]);

                Log::info("Asaas charge canceled for invoice {$invoice->id}");
                return true;
            }

            return false;
        } catch (\Exception $e) {
            Log::error("Asaas error canceling charge {$invoice->asaas_invoice_id}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obter URL de visualização da fatura no Asaas
     *
     * @param Invoice $invoice
     * @return string|null
     */
    public function getInvoiceViewUrl(Invoice $invoice): ?string
    {
        if (!$invoice->asaas_invoice_id) {
            return null;
        }

        $environment = config('asaas.environment', 'sandbox');
        $baseUrl = $environment === 'production'
            ? 'https://app.asaas.com/i'
            : 'https://sandbox.asaas.com/i';

        //codigo errado = pay_fm16jh9v2xo6kjz7, codigo certo fm16jh9v2xo6kjz7
        $invoiceId = preg_replace('/^pay_/', '', $invoice->asaas_invoice_id);
        return "{$baseUrl}/{$invoiceId}";
    }

    /**
     * Obter URL do boleto/PIX
     *
     * @param Invoice $invoice
     * @return array|null
     */
    public function getPaymentLinks(Invoice $invoice): ?array
    {
        try {
            $paymentData = $this->getPayment($invoice);

            if (!$paymentData) {
                return null;
            }

            return [
                'boleto_url' => $paymentData['bankSlip']['url'] ?? null,
                'boleto_barcode' => $paymentData['bankSlip']['barCode'] ?? null,
                'pix_url' => $paymentData['pixQrCode']['url'] ?? null,
                'pix_qr_code' => $paymentData['pixQrCode']['qrCode'] ?? null,
                'pix_copy_paste' => $paymentData['pixQrCode']['encodedImage'] ?? null,
            ];
        } catch (\Exception $e) {
            Log::error("Asaas error getting payment links for invoice {$invoice->id}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Construir payload do cliente para Asaas
     *
     * @param Customer $customer
     * @return array
     */
    private function buildCustomerPayload(Customer $customer): array
    {
        $payload = [
            'name' => $customer->name,
            'email' => $customer->email,
            'cpfCnpj' => $this->cleanDocument($customer->document ?? ''),
            'externalReference' => (string) $customer->id,
            ...$this->phoneFields((string) $customer->phone),
        ];

        // Adicionar endereço apenas se disponível
        if ($customer->address) {
            $payload['addressStreet'] = $customer->address;
            $payload['addressNumber'] = $customer->address_number ?? '0';
            if ($customer->address_complement) {
                $payload['addressComplement'] = $customer->address_complement;
            }
            if ($customer->city) {
                $payload['addressCity'] = $customer->city->name ?? '';
                $payload['addressState'] = $customer->city->state?->abbreviation ?? '';
            }
            if ($customer->postal_code) {
                $payload['addressPostalCode'] = $this->cleanPostalCode($customer->postal_code);
            }
        }

        // Log do payload para debug
        Log::debug("Asaas customer payload for customer {$customer->id}", $payload ?? []);

        return $payload;
    }

    /**
     * No Asaas, mobilePhone é o celular (é para onde vão SMS e WhatsApp) e phone é o telefone fixo.
     *
     * @return array<string, string>
     */
    private function phoneFields(string $phone): array
    {
        $digits = preg_replace('/\D/', '', $phone);

        if (in_array(strlen($digits), [12, 13], true) && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }

        if (preg_match('/^[1-9]{2}9\d{8}$/', $digits)) {
            return ['mobilePhone' => $digits];
        }

        return $digits === '' ? [] : ['phone' => $digits];
    }

    /**
     * Cria ou atualiza o cliente. Se o Asaas recusar o cadastro com o celular, reenvia o número como
     * telefone fixo, para um número mal digitado não impedir a cobrança.
     *
     * @param  array<string, mixed>  $payload
     */
    private function sendCustomer(string $method, string $url, array $payload): Response
    {
        $send = fn (array $data): Response => Http::withHeaders($this->getHeaders())
            ->timeout(config('asaas.timeout', 30))
            ->connectTimeout(config('asaas.connect_timeout', 10))
            ->{$method}($url, $data);

        $response = $send($payload);

        if ($response->status() !== 400 || ! isset($payload['mobilePhone'])) {
            return $response;
        }

        Log::warning("Asaas recusou o cadastro do cliente {$payload['externalReference']} com o celular; reenviando como telefone fixo.");

        $payload['phone'] = $payload['mobilePhone'];
        unset($payload['mobilePhone']);

        return $send($payload);
    }

    /**
     * Vencimento enviado ao Asaas: ele recusa cobrança com vencimento passado, então a fatura gerada
     * depois do vencimento vai vencendo hoje (a fatura mantém o vencimento original).
     */
    public static function chargeDueDate(CarbonInterface $dueDate): CarbonInterface
    {
        return $dueDate->copy()->startOfDay()->lt(today()) ? today() : $dueDate;
    }

    /**
     * Vencimento da cobrança devolvida pelo Asaas, quando difere do vencimento da fatura (vai para
     * invoices.asaas_due_date); null quando são iguais.
     *
     * @param  array<string, mixed>  $charge
     */
    public static function differentDueDate(Invoice $invoice, array $charge): ?string
    {
        $chargeDue = $charge['dueDate'] ?? null;

        return is_string($chargeDue) && $invoice->due_date && $chargeDue !== $invoice->due_date->format('Y-m-d')
            ? $chargeDue
            : null;
    }

    /**
     * Construir payload de cobrança para Asaas (público: as operações do sistema, em
     * App\Services\Asaas\ChargeOperations, criam a cobrança com o mesmo payload)
     *
     * @param Invoice $invoice
     * @return array
     */
    public function buildChargePayload(Invoice $invoice): array
    {
        // Usar o valor original se existir desconto, caso contrário usar o valor atual
        $chargeValue = $invoice->original_amount ?? $invoice->balance ?? $invoice->amount;

        // Definir tipo de cobrança - usar PIX para gerar QR code dinâmico
        $billingType = config('asaas.invoice.billing_type', 'PIX');

        $payload = [
            'customer' => $invoice->customer->asaas_customer_id,
            'description' => $invoice->notes ?? 'Mensalidade',
            'value' => $chargeValue,
            'dueDate' => self::chargeDueDate($invoice->due_date)->format('Y-m-d'),
            'billingType' => $billingType,
            'externalReference' => (string) $invoice->id,
        ];

        // Se existe desconto, adicionar ao payload
        if ($invoice->discount_value > 0) {
            $discountType = strtoupper($invoice->discount_type ?? 'PERCENTAGE');

            $payload['discount'] = [
                'value' => (float) $invoice->discount_value,
                'type' => $discountType, // PERCENTAGE ou FIXED
                'dueDateLimitDays' => 0, // 0 = até a data de vencimento
            ];
        }

        // Adicionar PIX dinâmico se configurado
        if (config('asaas.invoice.generate_pix', true)) {
            $payload['pixGenerationType'] = 'DYNAMIC';
        }

        // Notificar cliente se configurado
        if (config('asaas.invoice.notify_customer', true)) {
            $payload['notifyCustomer'] = true;
        }

        // Log do payload para debug
        Log::debug("Asaas charge payload for invoice {$invoice->id}", $payload ?? []);

        return $payload;
    }

    /**
     * Limpar documento (CPF/CNPJ)
     *
     * @param string $document
     * @return string
     */
    private function cleanDocument(string $document): string
    {
        return preg_replace('/[^0-9]/', '', $document);
    }

    /**
     * Limpar CEP
     *
     * @param string $postalCode
     * @return string
     */
    private function cleanPostalCode(string $postalCode): string
    {
        return preg_replace('/[^0-9]/', '', $postalCode);
    }

    /**
     * Obter headers para requisições
     *
     * @return array
     */
    private function getHeaders(): array
    {
        return [
            'Content-Type' => 'application/json',
            'User-Agent' => config('app.name') . '/1.0',
            'access_token' => $this->apiKey,
        ];
    }
}
