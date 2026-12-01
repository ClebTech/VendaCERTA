<?php
// Login, sessão e controle de acesso por perfil.

/** Dados de quem está logado, ou null. */
function usuario_logado(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

/** Loja do usuário logado (todas as consultas da loja filtram por ela). */
function empresa_id(): int
{
    return (int) ($_SESSION['usuario']['empresa_id'] ?? 0);
}

/** Página para onde cada perfil vai depois do login. */
function pagina_inicial(string $perfil): string
{
    return $perfil === 'admin_plataforma' ? 'empresas.php' : 'dashboard.php';
}

/**
 * Coloque no começo de toda página protegida.
 * Exemplo: $usuario = exigir_login(['administrador']);  (só administrador da loja)
 *          $usuario = exigir_login();                    (qualquer perfil logado)
 */
function exigir_login(array $perfisPermitidos = []): array
{
    $usuario = usuario_logado();

    if (!$usuario) {
        flash('aviso', 'Faça login para continuar.');
        redirecionar('index.php');
    }

    // Confere a cada página se o usuário (e a loja dele) continuam ativos.
    // Assim, se o administrador inativar alguém, o acesso cai na hora.
    $sql = db()->prepare(
        'SELECT u.status, e.status AS loja_ativa
         FROM usuario u LEFT JOIN empresa e ON e.id = u.empresa_id
         WHERE u.id = ?'
    );
    $sql->execute([$usuario['id']]);
    $situacao = $sql->fetch();

    $bloqueado = !$situacao
        || !$situacao['status']
        || ($usuario['empresa_id'] && !$situacao['loja_ativa']);
    if ($bloqueado) {
        encerrar_sessao();
        flash('erro', 'Acesso bloqueado. Conta inativa.');
        redirecionar('index.php');
    }

    if ($perfisPermitidos && !in_array($usuario['perfil'], $perfisPermitidos, true)) {
        flash('erro', 'Você não tem permissão para acessar essa página.');
        redirecionar(pagina_inicial($usuario['perfil']));
    }

    return $usuario;
}

/** Tenta entrar. Devolve null se deu certo, ou a mensagem de erro. */
function fazer_login(string $email, string $senha): ?string
{
    $sql = db()->prepare(
        'SELECT u.*, e.razao_social, e.status AS loja_ativa, e.cor_primaria, e.cor_secundaria, e.logo_url
         FROM usuario u LEFT JOIN empresa e ON e.id = u.empresa_id
         WHERE u.email = ?'
    );
    $sql->execute([$email]);
    $usuario = $sql->fetch();

    // Mesma mensagem para e-mail inexistente e senha errada (não revela quais e-mails existem)
    if (!$usuario || !password_verify($senha, $usuario['senha'])) {
        return 'E-mail ou senha incorretos.';
    }

    if (!$usuario['status'] || ($usuario['empresa_id'] && !$usuario['loja_ativa'])) {
        return 'Acesso bloqueado. Conta inativa.';
    }

    session_regenerate_id(true); // nova identificação de sessão a cada login (segurança)

    $_SESSION['usuario'] = [
        'id' => (int) $usuario['id'],
        'nome' => $usuario['nome'],
        'email' => $usuario['email'],
        'perfil' => $usuario['perfil'],
        'empresa_id' => $usuario['empresa_id'] ? (int) $usuario['empresa_id'] : null,
    ];
    $_SESSION['empresa'] = $usuario['empresa_id'] ? [
        'razao_social' => $usuario['razao_social'],
        'cor_primaria' => $usuario['cor_primaria'],
        'cor_secundaria' => $usuario['cor_secundaria'],
        'logo_url' => $usuario['logo_url'],
    ] : null;

    return null;
}

function encerrar_sessao(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}
