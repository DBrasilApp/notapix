<?php

namespace App\Http\Controllers\Empresa;

use App\Enums\Perfil;
use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Usuários da empresa: quem entra no NotaPix com o próprio e-mail e senha.
 * Todos têm o mesmo acesso (emitir, cancelar, cadastros, dados da empresa, certificado e usuários).
 * Ninguém é apagado: quem sai é desativado, e o histórico do que fez continua com o nome dele.
 */
class UsuarioController extends Controller
{
    public function index(Request $request): View
    {
        $empresa = $this->empresa($request);

        return view('empresa.usuarios.index', [
            'empresa' => $empresa,
            'usuarios' => $this->usuarios($empresa)->orderByDesc('ativo')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $empresa = $this->empresa($request);
        $dados = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'email.unique' => 'Este e-mail já é login de alguém no NotaPix. Use outro e-mail.',
        ], [
            'name' => 'nome',
            'password' => 'senha',
        ]);

        $usuario = User::create([
            'name' => $dados['name'],
            'email' => $dados['email'],
            'password' => $dados['password'],
            'perfil' => Perfil::Empresa,
            'empresa_id' => $empresa->id,
            'ativo' => true,
        ]);
        Auditoria::registrar('usuario_criado', $usuario, ['empresa_id' => $empresa->id, 'email' => $usuario->email]);

        return redirect()->route('empresa.usuarios.index')
            ->with('sucesso', "Usuário {$usuario->name} criado. Passe para ele o e-mail {$usuario->email} e a senha que você definiu.");
    }

    /** Desativa (não entra mais) ou reativa um usuário. */
    public function ativo(Request $request, int $usuario): RedirectResponse
    {
        $empresa = $this->empresa($request);
        $alvo = $this->usuarios($empresa)->findOrFail($usuario);

        if ($alvo->ativo) {
            if ($alvo->is($request->user())) {
                return back()->with('erro', 'Você não pode desativar o seu próprio usuário.');
            }
            if ($this->usuarios($empresa)->where('ativo', true)->count() <= 1) {
                return back()->with('erro', 'A empresa precisa de pelo menos um usuário ativo.');
            }
        }

        $alvo->forceFill(['ativo' => ! $alvo->ativo])->save();
        Auditoria::registrar($alvo->ativo ? 'usuario_reativado' : 'usuario_desativado', $alvo, ['empresa_id' => $empresa->id]);

        return back()->with('sucesso', $alvo->ativo
            ? "{$alvo->name} pode entrar no NotaPix de novo."
            : "{$alvo->name} foi desativado e não consegue mais entrar. As notas que ele emitiu continuam no sistema.");
    }

    public function senha(Request $request, int $usuario): RedirectResponse
    {
        $empresa = $this->empresa($request);
        $alvo = $this->usuarios($empresa)->findOrFail($usuario);
        $dados = $request->validateWithBag('senha'.$alvo->id, [
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [], ['password' => 'senha']);

        $alvo->forceFill(['password' => $dados['password']])->save();
        Auditoria::registrar('usuario_senha_trocada', $alvo, ['empresa_id' => $empresa->id]);

        return back()->with('sucesso', "Senha de {$alvo->name} trocada. Passe a nova senha para ele.");
    }

    private function usuarios(Empresa $empresa)
    {
        return User::query()->where('empresa_id', $empresa->id)->where('perfil', Perfil::Empresa);
    }

    private function empresa(Request $request): Empresa
    {
        return $request->user()->empresa;
    }
}
