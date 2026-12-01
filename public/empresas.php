<?php
// Empresas (UC13 - Gerenciar empresas). Só o administrador da plataforma acessa.
// Lista as lojas, cadastra uma loja nova junto com o administrador dela,
// edita os dados e inativa/reativa.

require __DIR__ . '/../includes/inicio.php';
exigir_login(['admin_plataforma']);

$erros = [];
$editandoId = (int) ($_GET['editar'] ?? 0);
$dados = [
    'razao_social' => '', 'cnpj' => '', 'telefone' => '', 'email' => '', 'endereco' => '',
    'admin_nome' => '', 'admin_email' => '',
];

// ===================== Ações (formulários enviados) =====================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $acao = $_POST['acao'] ?? '';

    // ---- Inativar / reativar loja ----
    if ($acao === 'status') {
        $sql = db()->prepare('UPDATE empresa SET status = NOT status WHERE id = ?');
        $sql->execute([(int) ($_POST['id'] ?? 0)]);
        flash('sucesso', 'Situação da loja atualizada.');
        redirecionar('empresas.php');
    }

    // ---- Cadastrar ou editar loja ----
    if ($acao === 'salvar') {
        $id = (int) ($_POST['id'] ?? 0);
        foreach ($dados as $campo => $valor) {
            $dados[$campo] = trim($_POST[$campo] ?? '');
        }
        $dados['email'] = mb_strtolower($dados['email']);
        $dados['admin_email'] = mb_strtolower($dados['admin_email']);
        $senha = $_POST['admin_senha'] ?? '';

        // Validações dos dados da loja
        if ($dados['razao_social'] === '') {
            $erros['razao_social'] = 'Informe a razão social.';
        }
        if (!cnpj_valido($dados['cnpj'])) {
            $erros['cnpj'] = 'CNPJ inválido.';
        } else {
            $dados['cnpj'] = formatar_cnpj($dados['cnpj']);
            $sql = db()->prepare('SELECT COUNT(*) FROM empresa WHERE cnpj = ? AND id <> ?');
            $sql->execute([$dados['cnpj'], $id]);
            if ($sql->fetchColumn() > 0) {
                $erros['cnpj'] = 'CNPJ já cadastrado para outra loja.'; // UC13 FA01
            }
        }
        if ($dados['email'] !== '' && !email_valido($dados['email'])) {
            $erros['email'] = 'E-mail inválido.';
        }

        // Validações do administrador da loja (só no cadastro)
        if (!$id) {
            if ($dados['admin_nome'] === '') {
                $erros['admin_nome'] = 'Informe o nome do administrador.';
            }
            if (!email_valido($dados['admin_email'])) {
                $erros['admin_email'] = 'E-mail inválido.';
            } else {
                $sql = db()->prepare('SELECT COUNT(*) FROM usuario WHERE email = ?');
                $sql->execute([$dados['admin_email']]);
                if ($sql->fetchColumn() > 0) {
                    $erros['admin_email'] = 'Este e-mail já é usado por outro usuário.';
                }
            }
            if (mb_strlen($senha) < 6) {
                $erros['admin_senha'] = 'A senha precisa ter pelo menos 6 caracteres.';
            }
        }

        if (!$erros) {
            if ($id) {
                $sql = db()->prepare(
                    'UPDATE empresa SET razao_social = ?, cnpj = ?, telefone = ?, email = ?, endereco = ? WHERE id = ?'
                );
                $sql->execute([$dados['razao_social'], $dados['cnpj'], $dados['telefone'], $dados['email'], $dados['endereco'], $id]);
                flash('sucesso', 'Dados da loja atualizados.');
            } else {
                // Loja e administrador são gravados juntos: ou grava os dois, ou nenhum
                db()->beginTransaction();
                $sql = db()->prepare(
                    'INSERT INTO empresa (razao_social, cnpj, telefone, email, endereco, cor_primaria, cor_secundaria)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $sql->execute([$dados['razao_social'], $dados['cnpj'], $dados['telefone'], $dados['email'], $dados['endereco'], '#0284C7', '#0F172A']);
                $empresaId = (int) db()->lastInsertId();

                $sql = db()->prepare(
                    "INSERT INTO usuario (empresa_id, nome, perfil, email, senha) VALUES (?, ?, 'administrador', ?, ?)"
                );
                $sql->execute([$empresaId, $dados['admin_nome'], $dados['admin_email'], password_hash($senha, PASSWORD_DEFAULT)]);
                db()->commit();

                flash('sucesso', 'Loja cadastrada. O administrador já pode entrar com o e-mail ' . $dados['admin_email'] . '.');
            }
            redirecionar('empresas.php');
        }

        $editandoId = $id; // deu erro: reabre o formulário com o que foi digitado
    }
} elseif ($editandoId) {
    // Abriu a edição: carrega os dados da loja no formulário
    $sql = db()->prepare('SELECT * FROM empresa WHERE id = ?');
    $sql->execute([$editandoId]);
    $loja = $sql->fetch();
    if (!$loja) {
        flash('erro', 'Loja não encontrada.');
        redirecionar('empresas.php');
    }
    $dados = array_merge($dados, array_intersect_key($loja, $dados));
}

// ===================== Listagem =====================

$busca = trim($_GET['q'] ?? '');
$sql = db()->prepare(
    'SELECT e.id, e.razao_social, e.cnpj, e.status, COUNT(u.id) AS usuarios
     FROM empresa e
     LEFT JOIN usuario u ON u.empresa_id = e.id
     WHERE e.razao_social LIKE ? OR e.cnpj LIKE ?
     GROUP BY e.id
     ORDER BY e.razao_social'
);
$sql->execute(['%' . $busca . '%', '%' . $busca . '%']);
$lojas = $sql->fetchAll();


$titulo = 'Empresas';
$menuAtivo = 'empresas';
require __DIR__ . '/../includes/topo.php';
?>

<div class="cabecalho">
    <div>
        <h1>Lojas cadastradas</h1>
        <p>Cadastre e gerencie as lojas de roupa que usam o VendaCerta</p>
    </div>
    <?php if ($editandoId): ?>
        <div class="cabecalho-acoes">
            <a href="empresas.php" class="botao"><?= icone('mais', 16) ?>Nova loja</a>
        </div>
    <?php endif; ?>
</div>

<div class="linha">
    <section class="cartao largo">
        <form method="get" class="barra-filtros" style="padding: 0">
            <input class="entrada" type="search" name="q" value="<?= e($busca) ?>"
                   placeholder="Buscar por razão social ou CNPJ" aria-label="Buscar">
            <button type="submit" class="botao botao-secundario">Buscar</button>
        </form>

        <div class="tabela-rolagem">
            <table class="tabela">
                <thead><tr><th>Razão social</th><th>CNPJ</th><th>Usuários</th><th>Status</th><th>Ações</th></tr></thead>
                <tbody>
                <?php foreach ($lojas as $loja): ?>
                    <tr>
                        <td class="forte"><?= e($loja['razao_social']) ?></td>
                        <td class="suave"><?= e($loja['cnpj']) ?></td>
                        <td><?= (int) $loja['usuarios'] ?></td>
                        <td>
                            <span class="selo <?= $loja['status'] ? 'selo-sucesso' : 'selo-neutro' ?>">
                                <?= $loja['status'] ? 'Ativa' : 'Inativa' ?>
                            </span>
                        </td>
                        <td class="acoes">
                            <div class="acoes-links">
                                <a href="empresas.php?editar=<?= (int) $loja['id'] ?>">Editar</a>
                                <form method="post"
                                      onsubmit="return confirm('<?= $loja['status']
                                          ? 'Inativar esta loja? Os usuários dela não conseguirão mais entrar.'
                                          : 'Reativar esta loja?' ?>')">
                                    <?= campo_csrf() ?>
                                    <input type="hidden" name="acao" value="status">
                                    <input type="hidden" name="id" value="<?= (int) $loja['id'] ?>">
                                    <button type="submit" class="botao-link<?= $loja['status'] ? ' perigo' : '' ?>">
                                        <?= $loja['status'] ? 'Inativar' : 'Reativar' ?>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$lojas): ?>
                    <tr><td colspan="5" class="tabela-vazia">
                        <?= $busca !== '' ? 'Nenhuma loja encontrada para essa busca.' : 'Nenhuma loja cadastrada.' ?>
                    </td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <form method="post" action="empresas.php<?= $editandoId ? '?editar=' . $editandoId : '' ?>" class="cartao estreito formulario" novalidate>
        <?= campo_csrf() ?>
        <input type="hidden" name="acao" value="salvar">
        <input type="hidden" name="id" value="<?= $editandoId ?>">

        <h2><?= $editandoId ? 'Editar loja' : 'Nova loja' ?></h2>
        <?php if ($erros): ?>
            <div class="alerta alerta-erro" role="alert">Confira os campos destacados.</div>
        <?php endif; ?>

        <span class="titulo-secao">Dados da loja</span>
        <label class="campo">Razão social
            <input name="razao_social" value="<?= e($dados['razao_social']) ?>" required>
            <?= erro_campo($erros, 'razao_social') ?>
        </label>
        <div class="grade-campos">
            <label class="campo">CNPJ
                <input name="cnpj" value="<?= e($dados['cnpj']) ?>" placeholder="00.000.000/0000-00" inputmode="numeric" required>
                <?= erro_campo($erros, 'cnpj') ?>
            </label>
            <label class="campo">Telefone
                <input name="telefone" value="<?= e($dados['telefone']) ?>" placeholder="(00) 0000-0000">
            </label>
        </div>
        <label class="campo">E-mail da loja
            <input type="email" name="email" value="<?= e($dados['email']) ?>">
            <?= erro_campo($erros, 'email') ?>
        </label>
        <label class="campo">Endereço
            <input name="endereco" value="<?= e($dados['endereco']) ?>">
        </label>

        <?php if (!$editandoId): ?>
            <span class="titulo-secao separador">Administrador da loja</span>
            <label class="campo">Nome
                <input name="admin_nome" value="<?= e($dados['admin_nome']) ?>" required>
                <?= erro_campo($erros, 'admin_nome') ?>
            </label>
            <div class="grade-campos">
                <label class="campo">E-mail de acesso
                    <input type="email" name="admin_email" value="<?= e($dados['admin_email']) ?>" required>
                    <?= erro_campo($erros, 'admin_email') ?>
                </label>
                <label class="campo">Senha inicial
                    <input type="password" name="admin_senha" autocomplete="new-password" required>
                    <?= erro_campo($erros, 'admin_senha') ?>
                </label>
            </div>
            <span class="campo-ajuda">O administrador entra com esse e-mail e senha e cadastra o restante da loja.</span>
        <?php endif; ?>

        <div class="cabecalho-acoes">
            <button type="submit" class="botao"><?= $editandoId ? 'Salvar alterações' : 'Cadastrar loja' ?></button>
            <?php if ($editandoId): ?>
                <a href="empresas.php" class="botao botao-contorno">Cancelar</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
