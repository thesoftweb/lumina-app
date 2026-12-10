<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_uses_the_institution_phone_on_whatsapp(): void
    {
        Company::create(['name' => 'Colégio Teste', 'email' => 'contato@colegio.test', 'phone' => '(83) 98888-7777']);

        $this->get('/')
            ->assertOk()
            ->assertSee('https://wa.me/5583988887777?text=', false)
            ->assertSee('(83) 98888-7777')
            ->assertDontSee('3456-7890')
            // O formulário antigo dizia "enviado" sem enviar nada
            ->assertDontSee('contactForm', false)
            ->assertDontSee('Mensagem enviada');
    }

    public function test_without_a_registered_phone_only_the_email_is_offered(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertDontSee('wa.me', false)
            ->assertDontSee('3456-7890')
            ->assertSee('mailto:educa.ceci@gmail.com', false);
    }
}
