<?php
// Vendedores (UC06 - Gerenciar vendedores). Só o administrador da loja acessa.
// Lista a equipe com o total vendido no mês e o andamento da meta atual.

require __DIR__ . '/../includes/inicio.php';
exigir_login(['administrador']);
$lojaId = empresa_id();

$erros = [];
$editandoId = (int) ($_GET['editar'] ?? 0);
$form = ['nome' => '', 'contato' => '', 'usuario_id' => '', 'status' => 1];

/** Usuários com perfil vendedor que ainda não estão ligados a outro vendedor. */
function usuarios_livres(int $lojaId, int $vendedorId): array
{
    $sql = db()->prepare(
        "SELECT u.id, u.nome, u.email FROM usuario u
         WHERE u.empresa_id = ? AND u.perfil = 'vendedor'
           AND NOT EXISTS (SELECT 1 FROM vendedor ve WHERE ve.usuario_id = u.id AND ve.id <> ?)
         ORDER BY u.nome"
    );
    $sql->execute([$lojaId, $vendedorId]);
    return $sql->fetchAll();
}

// ===================== Ações =====================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    $acao = $_POST['acao'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($id) {
        $sql = db()->prepare('SELECT id FROM vendedor WHERE id = ? AND empresa_id = ?');
        $sql->execute([$id, $lojaId]);
        if (!$sql->fetch()) {
            flash('erro', 'Vendedor não encontrado.');
            redirecionar('vendedores.php');
        }
    }

    if ($acao === 'status') {
        db()->prepare('UPDATE vendedor SET status = NOT status WHERE id = ?')->execute([$id]);
        flash('sucesso', 'Situação do vendedor atualizada.');
        redirecionar('vendedores.php');
    }

    if ($acao === 'salvar') {
        $form = [
            'nome' => trim($_POST['nome'] ?? ''),
            'contato' => trim($_POST['contato'] ?? ''),
            'usuario_id' => $_POST['usuario_id'] ?? '',
            'status' => isset($_POST['status']) ? 1 : 0,
        ];

        if ($form['nome'] === '') {
            $erros['nome'] = 'Informe o nome do vendedor.';
        }
        if ($form['usuario_id'] !== '' && !in_array((int) $form['usuario_id'], array_column(usuarios_livres($lojaId, $id), 'id'))) {
            $erros['usuario_id'] = 'Esse usuário não pode ser ligado a este vendedor.';
        }

        if (!$erros) {
            $usuarioId = $form['usuario_id'] !== '' ? (int) $form['usuario_id'] : null;
            if ($id) {
                $sql = db()->prepare('UPDATE vendedor SET nome = ?, contato = ?, usuario_id = ?, status = ? WHERE id = ?');
                $sql->execute([$form['nome'], $form['contato'], $usuarioId, $form['status'], $id]);
                flash('sucesso', 'Vendedor atualizado.');
            } else {
                $sql = db()->prepare('INSERT INTO vendedor (empresa_id, nome, contato, usuario_id, status) VALUES (?, ?, ?, ?, ?)');
                $sql->execute([$lojaId, $form['nome'], $form['contato'], $usuarioId, $form['status']]);
                flash('sucesso', 'Vendedor cadastrado.');
            }
            redirecionar('vendedores.php');
        }
        $editandoId = $id;
    }
} elseif ($editandoId) {
    $sql = db()->prepare('SELECT nome, contato, usuario_id, status FROM vendedor WHERE id = ? AND empresa_id = ?');
    $sql->execute([$editandoId, $lojaId]);
    $vendedor = $sql->fetch();
    if (!$vendedor) {
        flash('erro', 'Vendedor não encontrado.');
        redirecionar('vendedores.php');
    }
    $form = array_map(fn ($v) => $v ?? '', $vendedor);
}

// ===================== Ranking do mês =====================

$inicioMes = date('Y-m-01');
$inicioProximoMes = date('Y-m-01', strtotime('first day of next month'));
$hoje = date('Y-m-d');

$sql = db()->prepare(
    "SELECT ve.*, u.email AS acesso,
            (SELECT COALESCE(SUM(v.valor_total), 0) FROM venda v
             WHERE v.vendedor_id = ve.id AND v.status <> 'Cancelada'
               AND v.data_venda >= ? AND v.data_venda < ?) AS vendido_mes,
            (SELECT m.valor_estipulado FROM meta m
             WHERE m.vendedor_id = ve.id AND ? BETWEEN m.periodo_inicio AND m.periodo_fim
             ORDER BY m.id DESC LIMIT 1) AS meta_atual
     FROM vendedor ve
     LEFT JOIN usuario u ON u.id = ve.usuario_id
     WHERE ve.empresa_id = ?
     ORDER BY ve.status DESC, vendido_mes DESC, ve.nome"
);
$sql->execute([$inicioMes, $inicioProximoMes, $hoje, $lojaId]);
$vendedores = $sql->fetchAll();

$usuariosLivres = usuarios_livres($lojaId, $editandoId);

$meses = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

$titulo = 'Vendedores';
$menuAtivo = 'vendedores';
require __DIR__ . '/../includes/topo.php';
?>

<div class="cabecalho">
    <div>
        <h1>Vendedores</h1>
        <p>Cadastro, desempenho e ranking da equipe</p>
    </div>
    <?php if ($editandoId): ?>
        <div class="cabecalho-acoes"><a href="vendedores.php" class="botao"><?= icone('mais', 16) ?>Novo vendedor</a></div>
    <?php endif; ?>
</div>

<div class="linha">
    <section class="cartao largo">
        <h2>Ranking de <?= $meses[(int) date('n')] ?></h2>
        <div class="tabela-rolagem">
            <table class="tabela">
                <thead><tr><th>Pos.</th><th>Vendedor</th><th>Vendido no mês</th><th>Meta atual</th><th>Ações</th></tr></thead>
                <tbody>
                <?php $posicao = 0; foreach ($vendedores as $v): ?>
                    <?php
                    $percentual = $v['meta_atual'] > 0 ? (int) round($v['vendido_mes'] / $v['meta_atual'] * 100) : null;
                    ?>
                    <tr>
                        <td class="forte"><?= $v['status'] ? ++$posicao : '—' ?></td>
                        <td>
                            <div class="pessoa">
                                <span class="avatar avatar-pequeno" aria-hidden="true"><?= e(iniciais($v['nome'])) ?></span>
                                <span>
                                    <strong><?= e($v['nome']) ?><?php if (!$v['status']): ?> <span class="selo selo-neutro">Inativo</span><?php endif; ?></strong>
                                    <small><?= e($v['acesso'] ?? 'Sem acesso ao sistema') ?></small>
                                </span>
                            </div>
                        </td>
                        <td class="forte"><?= moeda($v['vendido_mes']) ?></td>
                        <td style="min-width: 140px">
                            <?php if ($percentual === null): ?>
                                <span class="suave">Sem meta</span>
                            <?php else: ?>
                                <div class="meta-mini">
                                    <div class="progresso"><span class="<?= $percentual >= 100 ? 'batida' : '' ?>" style="width: <?= min($percentual, 100) ?>%"></span></div>
                                    <span class="forte"><?= $percentual ?>%</span>
                                </div>
                                <small class="suave">de <?= moeda($v['meta_atual']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="acoes">
                            <div class="acoes-links">
                                <a href="vendedores.php?editar=<?= (int) $v['id'] ?>">Editar</a>
                                <form method="post">
                                    <?= campo_csrf() ?>
                                    <input type="hidden" name="acao" value="status">
                                    <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                                    <button type="submit" class="botao-link<?= $v['status'] ? ' perigo' : '' ?>"><?= $v['status'] ? 'Inativar' : 'Ativar' ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$vendedores): ?>
                    <tr><td colspan="5" class="tabela-vazia">Nenhum vendedor cadastrado.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <p class="campo-ajuda" style="margin: 0">O vendido no mês soma as vendas concluídas e pendentes; as canceladas ficam de fora.</p>
    </section>

    <form method="post" action="vendedores.php<?= $editandoId ? '?editar=' . $editandoId : '' ?>" class="cartao estreito formulario" novalidate>
        <?= campo_csrf() ?>
        <input type="hidden" name="acao" value="salvar">
        <input type="hidden" name="id" value="<?= $editandoId ?>">
        <h2><?= $editandoId ? 'Editar vendedor' : 'Novo vendedor' ?></h2>

        <label class="campo">Nome
            <input name="nome" value="<?= e($form['nome']) ?>" required>
            <?= erro_campo($erros, 'nome') ?>
        </label>
        <label class="campo">Contato
            <input name="contato" value="<?= e($form['contato']) ?>" placeholder="(00) 00000-0000">
        </label>
        <label class="campo">Usuário de acesso
            <select name="usuario_id">
                <option value="">Sem acesso ao sistema</option>
                <?php foreach ($usuariosLivres as $u): ?>
                    <option value="<?= (int) $u['id'] ?>" <?= (string) $u['id'] === (string) $form['usuario_id'] ? 'selected' : '' ?>>
                        <?= e($u['nome'] . ' (' . $u['email'] . ')') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <span class="campo-ajuda">Para o vendedor entrar no sistema, crie um usuário com perfil Vendedor em
                <a href="configuracoes.php?aba=usuarios">Configurações › Usuários</a>. Ele já aparece aqui ligado a um vendedor.</span>
            <?= erro_campo($erros, 'usuario_id') ?>
        </label>
        <label class="campo-check"><input type="checkbox" name="status" <?= $form['status'] ? 'checked' : '' ?>> Vendedor ativo (aparece na hora da venda)</label>

        <div class="cabecalho-acoes">
            <button type="submit" class="botao"><?= $editandoId ? 'Salvar alterações' : 'Salvar vendedor' ?></button>
            <?php if ($editandoId): ?><a href="vendedores.php" class="botao botao-contorno">Cancelar</a><?php endif; ?>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
