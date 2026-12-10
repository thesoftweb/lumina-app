{{-- Pagamento por PIX: mostra o QR Code e acompanha a fatura até o pagamento ser confirmado. --}}
<div id="pixModal" class="fixed inset-0 z-50 hidden items-end justify-center bg-black/50 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="pixTitle">
    <div class="max-h-[95vh] w-full overflow-y-auto rounded-t-2xl bg-white p-6 shadow-xl sm:mx-4 sm:max-w-md sm:rounded-2xl">
        <div class="mb-4 flex items-start justify-between gap-4">
            <h2 id="pixTitle" class="text-xl font-bold text-azul-principal">Pagar com PIX</h2>
            <button type="button" id="pixClose" class="portal-focus -m-2 rounded-lg p-2 text-gray-500 hover:text-gray-800" aria-label="Fechar">
                <svg aria-hidden="true" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18 18 6M6 6l12 12" /></svg>
            </button>
        </div>
        <div id="pixBody" aria-live="polite"></div>
    </div>
</div>

<script>
    (() => {
        const modal = document.getElementById('pixModal');
        const body = document.getElementById('pixBody');
        const pendingUrl = @json(route('portal.invoices.pending'));
        const pendingIds = @json($pendingIds ?? []);
        const POLL_MS = 5000;
        const GIVE_UP_MS = 20 * 60 * 1000;
        let statusUrl = null;
        let timer = null;
        let startedAt = 0;
        let polls = 0;
        let paid = false;

        const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        const json = (url, method = 'GET') => fetch(url, {
            method,
            headers: { Accept: 'application/json', ...(method === 'POST' ? { 'X-CSRF-TOKEN': csrf } : {}) },
        });
        let session = 0;
        const spinner = '<span class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-gray-300 border-t-azul-principal align-[-2px]"></span>';

        const show = (html) => {
            body.innerHTML = html;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        };

        const close = () => {
            clearTimeout(timer);
            session++;
            statusUrl = null;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            if (paid) window.location.reload();
        };

        const error = (message) => show(`<p class="rounded-lg bg-red-50 p-4 text-red-700">${esc(message)}</p>`);

        const waiting = (text) => {
            const line = document.getElementById('pixWaiting');
            if (line) line.innerHTML = text;
        };

        const confirmed = () => {
            paid = true;
            clearTimeout(timer);
            show(`
                <div class="py-6 text-center">
                    <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-verde-claro text-verde-secundaria">
                        <svg aria-hidden="true" class="h-9 w-9" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m5 13 4 4L19 7" /></svg>
                    </div>
                    <p class="mt-4 text-2xl font-extrabold text-verde-secundaria">Pagamento confirmado!</p>
                    <p class="mt-2 text-gray-600">Obrigado. A fatura já aparece como paga, com o recibo.</p>
                    <button type="button" class="js-pix-done portal-focus mt-6 min-h-11 w-full rounded-lg bg-azul-principal px-4 font-bold text-white hover:bg-azul-hover">Concluir</button>
                </div>`);
            body.querySelector('.js-pix-done').addEventListener('click', close);
        };

        const schedule = () => {
            clearTimeout(timer);
            if (paid || !statusUrl) return;
            if (Date.now() - startedAt > GIVE_UP_MS) {
                waiting('Ainda não recebemos a confirmação. Se você já pagou, feche esta janela: a fatura muda sozinha em alguns minutos.');
                return;
            }
            timer = setTimeout(() => check(false), POLL_MS);
        };

        // A cada 30 segundos, depois do primeiro, pede ao sistema para conferir direto no banco (Asaas)
        const check = async (force) => {
            if (!statusUrl || paid) return;
            polls++;
            const verify = force || (Date.now() - startedAt > 30000 && polls % 6 === 0);
            try {
                const response = await json(statusUrl + (verify ? '?verificar=1' : ''));
                if (response.status === 401) return error('Sua sessão terminou. Entre novamente no portal.');
                const data = await response.json();
                if (data.paid) return confirmed();
            } catch (e) {
                // Sem conexão: tenta de novo no próximo ciclo
            }
            schedule();
        };

        const renderQr = (data) => {
            show(`
                <p class="font-bold text-gray-900">${esc(data.title)}</p>
                <p class="mt-1 text-sm text-gray-600">Vencimento ${esc(data.dueDate)}</p>
                <p class="mt-3 text-3xl font-extrabold text-azul-principal">${esc(data.amount)}</p>
                ${data.estimated ? '<p class="mt-1 text-xs text-gray-500">Valor estimado com multa e juros. O valor exato aparece no app do banco.</p>' : ''}
                <img src="data:image/png;base64,${esc(data.encodedImage)}" alt="QR Code do PIX" class="mx-auto my-4 h-56 w-56" />
                <p class="text-center text-sm text-gray-600">Abra o app do banco e escaneie o código, ou use o PIX copia e cola:</p>
                <div class="mt-3 flex gap-2">
                    <input type="text" readonly value="${esc(data.payload)}" aria-label="Código PIX copia e cola" class="min-w-0 flex-1 rounded-lg border border-gray-300 bg-gray-50 px-3 text-xs" />
                    <button type="button" class="js-pix-copy portal-focus min-h-11 flex-none rounded-lg bg-azul-principal px-4 text-sm font-bold text-white hover:bg-azul-hover">Copiar código</button>
                </div>
                ${data.expirationDate ? `<p class="mt-2 text-xs text-gray-500">Código válido até ${esc(data.expirationDate)}.</p>` : ''}
                <p id="pixWaiting" class="mt-5 rounded-lg bg-azul-claro px-4 py-3 text-sm font-semibold text-azul-hover">${spinner} Aguardando a confirmação do pagamento. Esta tela atualiza sozinha.</p>`);

            const copy = body.querySelector('.js-pix-copy');
            const input = body.querySelector('input');
            copy.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(input.value);
                } catch (e) {
                    input.select();
                    document.execCommand('copy');
                }
                copy.textContent = 'Copiado!';
                setTimeout(() => { copy.textContent = 'Copiar código'; }, 2500);
            });

            startedAt = Date.now();
            polls = 0;
            schedule();
        };

        // data-pix-method="POST": o pagamento (contribuição de evento) é criado ao abrir o PIX
        const open = async (button) => {
            clearTimeout(timer);
            paid = false;
            const current = ++session;
            statusUrl = button.dataset.statusUrl || null;
            show(`<p class="py-10 text-center text-gray-600">${spinner} Gerando o PIX...</p>`);
            try {
                const response = await json(button.dataset.pixUrl, button.dataset.pixMethod || 'GET');
                const data = await response.json();
                if (current !== session) return;
                if (response.status === 401) return error('Sua sessão terminou. Entre novamente no portal.');
                if (!response.ok || !data.success) return error(data.message || 'Não foi possível gerar o PIX. Tente novamente.');
                statusUrl = data.data.statusUrl || statusUrl;
                renderQr(data.data);
            } catch (e) {
                error('Sem conexão com o portal. Confira a internet e tente de novo.');
            }
        };

        document.querySelectorAll('.js-pix').forEach((button) => button.addEventListener('click', () => open(button)));
        document.getElementById('pixClose').addEventListener('click', close);
        modal.addEventListener('click', (event) => { if (event.target === modal) close(); });
        document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !modal.classList.contains('hidden')) close(); });

        // De volta do app do banco: confere na hora, sem esperar o próximo ciclo
        document.addEventListener('visibilitychange', async () => {
            if (document.visibilityState !== 'visible') return;
            if (statusUrl && !paid && !modal.classList.contains('hidden')) return check(true);
            if (!pendingIds.length) return;
            try {
                const data = await (await json(pendingUrl)).json();
                if (pendingIds.some((id) => !data.ids.includes(id))) window.location.reload();
            } catch (e) {
                // Sem conexão: a lista continua como está
            }
        });
    })();
</script>
