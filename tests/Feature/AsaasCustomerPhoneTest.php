<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Services\AsaasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AsaasCustomerPhoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['asaas.api_key' => 'test-key']);
    }

    /** @return array<string, array{?string, array<string, string>}> */
    public static function phones(): array
    {
        return [
            'celular formatado' => ['(83) 99999-1234', ['mobilePhone' => '83999991234']],
            'celular com 55' => ['+55 83 99999-1234', ['mobilePhone' => '83999991234']],
            'fixo' => ['(83) 3222-1234', ['phone' => '8332221234']],
            'sem telefone' => [null, []],
        ];
    }

    #[DataProvider('phones')]
    public function test_mobile_and_landline_go_to_their_own_fields(?string $phone, array $expected): void
    {
        Http::fake(fn (Request $request) => $request->method() === 'GET'
            ? Http::response(['data' => []])
            : Http::response(['id' => 'cus_1']));

        app(AsaasService::class)->createOrUpdateCustomer($this->customer(['phone' => $phone]));

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && array_intersect_key($request->data(), ['phone' => true, 'mobilePhone' => true]) === $expected);
    }

    public function test_an_existing_customer_is_updated_with_the_mobile(): void
    {
        Http::fake(['*' => Http::response(['id' => 'cus_9'])]);

        app(AsaasService::class)->createOrUpdateCustomer($this->customer(['asaas_customer_id' => 'cus_9']));

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && str_ends_with($request->url(), '/customers/cus_9')
            && $request['mobilePhone'] === '83999991234');
    }

    public function test_a_refused_mobile_does_not_stop_the_registration(): void
    {
        Http::fake(fn (Request $request) => match (true) {
            $request->method() === 'GET' => Http::response(['data' => []]),
            isset($request['mobilePhone']) => Http::response(['errors' => [['description' => 'Celular inválido']]], 400),
            default => Http::response(['id' => 'cus_1']),
        });
        $customer = $this->customer();

        app(AsaasService::class)->createOrUpdateCustomer($customer);

        $this->assertSame('cus_1', $customer->fresh()->asaas_customer_id);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && ($request['phone'] ?? null) === '83999991234');
    }

    private function customer(array $attributes = []): Customer
    {
        return Customer::create(array_merge([
            'name' => 'Responsável Teste',
            'email' => 'responsavel@teste.test',
            'document' => '12345678901',
            'phone' => '(83) 99999-1234',
        ], $attributes));
    }
}
