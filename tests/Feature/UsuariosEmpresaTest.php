<?php

namespace Tests\Feature;

use App\Enums\Perfil;
use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A empresa cadastra outros usuários, com o mesmo acesso do dono. */
class UsuariosEmpresaTest extends TestCase
{
    use RefreshDatabase;

    public function test_dono_cria_usuario_que_entra_e_ve_a_mesma_empresa(): void
    {
        $dono = User::factory()->create();

        $this->actingAs($dono)->get('/empresa/usuarios')->assertOk()->assertSee($dono->email)->assertSee('Novo usuário');

        $this->actingAs($dono)->post('/empresa/usuarios', [
            'name' => 'Maria Emissora', 'email' => 'maria@exemplo.com.br',
            'password' => 'SenhaForte123', 'password_confirmation' => 'SenhaForte123',
        ])->assertRedirect('/empresa/usuarios')->assertSessionHas('sucesso');

        $maria = User::where('email', 'maria@exemplo.com.br')->firstOrFail();
        $this->assertSame($dono->empresa_id, $maria->empresa_id);
        $this->assertSame(Perfil::Empresa, $maria->perfil);
        $this->assertTrue(Auditoria::where('acao', 'usuario_criado')->exists());

        // Entra com o próprio e-mail e senha, na mesma empresa, e cadastra outro usuário
        auth()->logout();
        $this->post('/entrar', ['email' => 'maria@exemplo.com.br', 'password' => 'SenhaForte123'])->assertRedirect();
        $this->assertAuthenticatedAs($maria);
        $this->get('/empresa/usuarios')->assertOk()->assertSee($dono->email);
        $this->get('/empresa/dados')->assertOk();
    }

    public function test_email_repetido_e_senha_que_nao_confere_sao_recusados(): void
    {
        $dono = User::factory()->create();
        $outro = User::factory()->create(); // de outra empresa

        $this->actingAs($dono)->post('/empresa/usuarios', [
            'name' => 'X', 'email' => $outro->email, 'password' => 'SenhaForte123', 'password_confirmation' => 'SenhaForte123',
        ])->assertSessionHasErrors(['email' => 'Este e-mail já é login de alguém no NotaPix. Use outro e-mail.']);

        $this->actingAs($dono)->post('/empresa/usuarios', [
            'name' => 'Y', 'email' => 'y@exemplo.com.br', 'password' => 'SenhaForte123', 'password_confirmation' => 'Outra',
        ])->assertSessionHasErrors('password');

        $this->assertSame(1, User::where('empresa_id', $dono->empresa_id)->count());
    }

    public function test_desativa_reativa_e_troca_senha(): void
    {
        $dono = User::factory()->create();
        $joao = User::factory()->create(['empresa_id' => $dono->empresa_id, 'name' => 'João']);

        $this->actingAs($dono)->put("/empresa/usuarios/{$joao->id}/ativo")->assertSessionHas('sucesso');
        $this->assertFalse($joao->fresh()->ativo);

        // Desativado não entra
        auth()->logout();
        $this->post('/entrar', ['email' => $joao->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($dono)->put("/empresa/usuarios/{$joao->id}/ativo");
        $this->assertTrue($joao->fresh()->ativo);

        $this->actingAs($dono)->put("/empresa/usuarios/{$joao->id}/senha", ['password' => 'NovaSenha123', 'password_confirmation' => 'NovaSenha123'])
            ->assertSessionHas('sucesso');
        auth()->logout();
        $this->post('/entrar', ['email' => $joao->email, 'password' => 'NovaSenha123']);
        $this->assertAuthenticatedAs($joao->fresh());
    }

    public function test_nao_desativa_a_si_mesmo_nem_mexe_em_usuario_de_outra_empresa(): void
    {
        $dono = User::factory()->create();
        $deFora = User::factory()->create();

        $this->actingAs($dono)->put("/empresa/usuarios/{$dono->id}/ativo")->assertSessionHas('erro');
        $this->assertTrue($dono->fresh()->ativo);

        $this->actingAs($dono)->put("/empresa/usuarios/{$deFora->id}/ativo")->assertNotFound();
        $this->actingAs($dono)->put("/empresa/usuarios/{$deFora->id}/senha", ['password' => 'NovaSenha123', 'password_confirmation' => 'NovaSenha123'])
            ->assertNotFound();
        $this->assertTrue($deFora->fresh()->ativo);
        $this->actingAs($dono)->get('/empresa/usuarios')->assertDontSee($deFora->email);
    }
}
