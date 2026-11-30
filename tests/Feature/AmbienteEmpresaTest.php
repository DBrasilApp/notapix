<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\GeraCertificados;
use Tests\TestCase;

/** A empresa passa de homologação (testes) para produção (notas reais) e volta. */
class AmbienteEmpresaTest extends TestCase
{
    use GeraCertificados, RefreshDatabase;

    public function test_tela_mostra_o_ambiente_e_o_botao(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/empresa/dados')->assertOk()
            ->assertSee('Homologação: notas de teste')->assertSee('Passar para produção');
    }

    public function test_sem_certificado_nao_vai_para_producao_e_exige_confirmacao(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/empresa/ambiente', ['ambiente' => 1])->assertSessionHasErrors('confirmo');
        $this->actingAs($user)->put('/empresa/ambiente', ['ambiente' => 1, 'confirmo' => '1'])->assertSessionHas('erro');
        $this->assertSame(Empresa::AMBIENTE_HOMOLOGACAO, $user->empresa->fresh()->ambiente);
    }

    public function test_passa_para_producao_e_volta(): void
    {
        Storage::fake('local');
        $empresa = Empresa::factory()->create(['cnpj' => '11222333000181', 'logradouro' => 'Rua A', 'numero' => '1',
            'bairro' => 'Centro', 'cep' => '29010000']);
        $user = User::factory()->create(['empresa_id' => $empresa->id]);
        $this->actingAs($user)->post('/empresa/certificado', [
            'arquivo' => UploadedFile::fake()->createWithContent('cert.pfx', $this->gerarPfx('11222333000181')),
            'senha' => 'senha-cert',
        ])->assertSessionHasNoErrors();
        $user->unsetRelation('empresa'); // nos testes o mesmo usuário atravessa as requisições

        $this->actingAs($user)->put('/empresa/ambiente', ['ambiente' => 1, 'confirmo' => '1'])->assertSessionHas('sucesso');
        $this->assertSame(Empresa::AMBIENTE_PRODUCAO, $empresa->fresh()->ambiente);
        $this->actingAs($user)->get('/empresa/dados')->assertSee('Produção: notas com valor fiscal')->assertSee('Voltar para homologação');

        $this->actingAs($user)->put('/empresa/ambiente', ['ambiente' => 2, 'confirmo' => '1']);
        $this->assertSame(Empresa::AMBIENTE_HOMOLOGACAO, $empresa->fresh()->ambiente);
    }

    public function test_comando_troca_o_ambiente(): void
    {
        $empresa = Empresa::factory()->create(['cnpj' => '11222333000181']);

        $this->artisan('empresa:ambiente', ['cnpj' => '11.222.333/0001-81', 'ambiente' => 'producao'])->assertSuccessful();
        $this->assertSame(Empresa::AMBIENTE_PRODUCAO, $empresa->fresh()->ambiente);
        $this->artisan('empresa:ambiente', ['cnpj' => '11222333000181', 'ambiente' => 'xyz'])->assertFailed();
    }
}
