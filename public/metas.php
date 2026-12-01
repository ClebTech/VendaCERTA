<?php
// Metas (UC09 - Acompanhar metas).
// Administrador: cadastra, edita e exclui metas e vê a equipe toda.
// Vendedor: vê apenas as próprias metas.
// O "realizado" de cada meta soma as vendas do vendedor dentro do período da meta (sem canceladas).

require __DIR__ . '/../includes/inicio.php';
$eu = exigir_login(['administrador', 'vendedor']);
$lojaId = empresa_id();
$ehAdmin = $eu['perfil'] === 'administrador';

$meses = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

// Mês exibido (?mes=2026-11). Padrão: mês atual.
$mes = preg_match('/^\d{4}-\d{2}$/', $_GET['mes'] ?? '') ? $_GET['mes'] : date('Y-m');
$inicioMes = $mes . '-01';
$fimMes = date('Y-m-t', strtotime($inicioMes));
$mesAnterior = date('Y-m', strtotime($inicioMes . ' -1 month'));
$mesSeguinte = date('Y-m', strtotime($inicioMes . ' +1 month'));
$nomeMes = $meses[(int) date('n', strtotime($inicioMes))] . ' de ' . date('Y', strtotime($inicioMes));

$erros = [];
$editandoId = $ehAdmin ? (int) ($_GET['editar'] ?? 0) : 0;
$form = ['vendedor_id' => '', 'periodo_inicio' => $inicioMes, 'periodo_fim' => $fimMes, 'valor_estipulado' => ''];

$sql = db()->prepare('SELECT id, nome FROM vendedor WHERE empresa_id = ? AND status = 1 ORDER BY nome');
$sql->execute([$lojaId]);
$vendedoresAtivos = $sql->fetchAll();

// ===================== Ações (só administrador) =====================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_csrf();
    if (!$ehAdmin) {
        flash('erro', 'Somente o administrador pode alterar metas.');
        redirecionar('metas.php');
    }
    $acao = $_POST['acao'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($id) {
        $sql = db()->prepare('SELECT id FROM meta WHERE id = ? AND empresa_id = ?');
        $sql->execute([$id, $lojaId]);
        if (!$sql->fetch()) {
            flash('erro', 'Meta não encontrada.');
            redirecionar('metas.php?mes=' . $mes);
        }
    }

    if ($acao === 'excluir') {
        db()->prepare('DELETE FROM meta WHERE id = ?')->execute([$id]);
        flash('sucesso', 'Meta excluída.');
        redirecionar('metas.php?mes=' . $mes);
    }

    if ($acao === 'salvar') {
        $form = [
            'vendedor_id' => (int) ($_POST['vendedor_id'] ?? 0),
            'periodo_inicio' => $_POST['periodo_inicio'] ?? '',
            'periodo_fim' => $_POST['periodo_fim'] ?? '',
            'valor_estipulado' => trim($_POST['valor_estipulado'] ?? ''),
        ];
        $valor = valor_para_numero($form['valor_estipulado']);
        $dataValida = fn ($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);

        if (!in_array($form['vendedor_id'], array_column($vendedoresAtivos, 'id'))) {
            $erros['vendedor_id'] = 'Escolha um vendedor ativo.';
        }
        if (!$dataValida($form['periodo_inicio'])) {
            $erros['periodo_inicio'] = 'Informe a data de início.';
        }
        if (!$dataValida($form['periodo_fim'])) {
            $erros['periodo_fim'] = 'Informe a data de fim.';
        } elseif (!isset($erros['periodo_inicio']) && $form['periodo_fim'] < $form['periodo_inicio']) {
            $erros['periodo_fim'] = 'A data de fim deve ser igual ou posterior ao início.';
        }
        if ($valor <= 0) {
            $erros['valor_estipulado'] = 'O valor da meta deve ser maior que zero.';
        }

        // Evita duas metas do mesmo vendedor no mesmo período (as vendas seriam contadas duas vezes)
        if (!$erros) {
            $sql = db()->prepare(
                'SELECT COUNT(*) FROM meta
                 WHERE vendedor_id = ? AND id <> ? AND periodo_inicio <= ? AND periodo_fim >= ?'
            );
            $sql->execute([$form['vendedor_id'], $id, $form['periodo_fim'], $form['periodo_inicio']]);
            if ($sql->fetchColumn() > 0) {
                $erros['periodo_inicio'] = 'Este vendedor já tem uma meta que cruza com esse período.';
            }
        }

        if (!$erros) {
            if ($id) {
                $sql = db()->prepare('UPDATE meta SET vendedor_id = ?, periodo_inicio = ?, periodo_fim = ?, valor_estipulado = ? WHERE id = ?');
                $sql->execute([$form['vendedor_id'], $form['periodo_inicio'], $form['periodo_fim'], $valor, $id]);
                flash('sucesso', 'Meta atualizada.');
            } else {
                $sql = db()->prepare('INSERT INTO meta (empresa_id, vendedor_id, periodo_inicio, periodo_fim, valor_estipulado) VALUES (?, ?, ?, ?, ?)');
                $sql->execute([$lojaId, $form['vendedor_id'], $form['periodo_inicio'], $form['periodo_fim'], $valor]);
                flash('sucesso', 'Meta cadastrada.');
            }
            redirecionar('metas.php?mes=' . substr($form['periodo_inicio'], 0, 7));
        }
        $editandoId = $id;
    }
} elseif ($editandoId) {
    $sql = db()->prepare('SELECT vendedor_id, periodo_inicio, periodo_fim, valor_estipulado FROM meta WHERE id = ? AND empresa_id = ?');
    $sql->execute([$editandoId, $lojaId]);
    $meta = $sql->fetch();
    if (!$meta) {
        flash('erro', 'Meta não encontrada.');
        redirecionar('metas.php');
    }
    $form = $meta;
    $form['valor_estipulado'] = numero_para_campo($meta['valor_estipulado']);
}

// ===================== Metas do mês (que cruzam com o mês exibido) =====================

$where = 'm.empresa_id = ? AND m.periodo_inicio <= ? AND m.periodo_fim >= ?';
$params = [$lojaId, $fimMes, $inicioMes];
if (!$ehAdmin) {
    $where .= ' AND ve.usuario_id = ?';
    $params[] = $eu['id'];
}

$sql = db()->prepare(
    "SELECT m.*, ve.nome AS vendedor, ve.status AS vendedor_ativo,
            (SELECT COALESCE(SUM(v.valor_total), 0) FROM venda v
             WHERE v.vendedor_id = m.vendedor_id AND v.status <> 'Cancelada'
               AND DATE(v.data_venda) BETWEEN m.periodo_inicio AND m.periodo_fim) AS realizado
     FROM meta m JOIN vendedor ve ON ve.id = m.vendedor_id
     WHERE $where
     ORDER BY ve.nome, m.periodo_inicio"
);
$sql->execute($params);
$metas = $sql->fetchAll();

$totalMeta = array_sum(array_column($metas, 'valor_estipulado'));
$totalRealizado = array_sum(array_column($metas, 'realizado'));
$percentualGeral = $totalMeta > 0 ? (int) round($totalRealizado / $totalMeta * 100) : 0;

$titulo = 'Metas';
$menuAtivo = 'metas';
require __DIR__ . '/../includes/topo.php';
?>

<div class="cabecalho">
    <div>
        <h1>Metas</h1>
        <p><?= $ehAdmin ? 'Acompanhamento das metas individuais e da loja' : 'Suas metas de vendas' ?></p>
    </div>
    <nav class="navegar-mes" aria-label="Escolher mês">
        <a href="metas.php?mes=<?= $mesAnterior ?>" class="botao botao-contorno" aria-label="Mês anterior">←</a>
        <strong><?= e(ucfirst($nomeMes)) ?></strong>
        <a href="metas.php?mes=<?= $mesSeguinte ?>" class="botao botao-contorno" aria-label="Mês seguinte">→</a>
    </nav>
</div>

<?php if ($metas): ?>
    <section class="faixa-meta">
        <div>
            <span class="faixa-meta-rotulo"><?= $ehAdmin ? 'META COLETIVA DA LOJA' : 'SUA META NO MÊS' ?></span>
            <div class="faixa-meta-valores">
                <div><strong><?= moeda($totalRealizado) ?></strong><span>Realizado</span></div>
                <div><strong class="claro"><?= moeda($totalMeta) ?></strong><span>Meta</span></div>
            </div>
        </div>
        <div class="faixa-meta-geral">
            <div class="anel" role="img" aria-label="<?= $percentualGeral ?>% da meta" style="--pct: <?= min($percentualGeral, 100) ?>">
                <span><?= $percentualGeral ?>%</span>
            </div>
            <div>
                <strong>Desempenho geral</strong>
                <span><?= $totalRealizado >= $totalMeta ? 'Meta batida!' : 'Faltam ' . moeda($totalMeta - $totalRealizado) . ' para o objetivo' ?></span>
            </div>
        </div>
    </section>
<?php endif; ?>

<div class="grade-metas">
    <?php foreach ($metas as $m): ?>
        <?php
        $pct = (int) round($m['realizado'] / $m['valor_estipulado'] * 100);
        $falta = $m['valor_estipulado'] - $m['realizado'];
        ?>
        <article class="cartao">
            <div class="pessoa">
                <span class="avatar" aria-hidden="true"><?= e(iniciais($m['vendedor'])) ?></span>
                <span>
                    <strong><?= e($m['vendedor']) ?><?php if (!$m['vendedor_ativo']): ?> <span class="selo selo-neutro">Inativo</span><?php endif; ?></strong>
                    <small><?= data_br($m['periodo_inicio']) ?> a <?= data_br($m['periodo_fim']) ?></small>
                </span>
            </div>
            <div class="formulario" style="gap: 8px">
                <div class="linha-total"><span class="suave">Meta</span><strong><?= moeda($m['valor_estipulado']) ?></strong></div>
                <div class="linha-total"><span class="suave">Vendas realizadas</span><strong><?= moeda($m['realizado']) ?></strong></div>
                <div class="linha-total"><span class="suave">Falta para a meta</span>
                    <strong class="<?= $falta > 0 ? 'texto-destaque' : 'texto-sucesso' ?>"><?= $falta > 0 ? moeda($falta) : 'Meta batida' ?></strong>
                </div>
            </div>
            <div class="meta-mini">
                <div class="progresso"><span class="<?= $pct >= 100 ? 'batida' : '' ?>" style="width: <?= min($pct, 100) ?>%"></span></div>
                <strong><?= $pct ?>%</strong>
            </div>
            <?php if ($ehAdmin): ?>
                <div class="acoes-links">
                    <a href="metas.php?mes=<?= $mes ?>&amp;editar=<?= (int) $m['id'] ?>#form-meta">Editar</a>
                    <form method="post" onsubmit="return confirm('Excluir a meta de <?= e($m['vendedor']) ?>?')">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="acao" value="excluir">
                        <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                        <button type="submit" class="botao-link perigo">Excluir</button>
                    </form>
                </div>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>

    <?php if (!$metas): ?>
        <div class="cartao tabela-vazia" style="grid-column: 1 / -1">
            Nenhuma meta cadastrada para <?= e($nomeMes) ?>.
        </div>
    <?php endif; ?>
</div>

<?php if ($ehAdmin): ?>
    <form method="post" id="form-meta" class="cartao formulario" style="max-width: 720px"
          action="metas.php?mes=<?= $mes ?><?= $editandoId ? '&amp;editar=' . $editandoId : '' ?>" novalidate>
        <?= campo_csrf() ?>
        <input type="hidden" name="acao" value="salvar">
        <input type="hidden" name="id" value="<?= $editandoId ?>">
        <h2><?= $editandoId ? 'Editar meta' : 'Nova meta' ?></h2>
        <div class="grade-campos">
            <label class="campo">Vendedor
                <select name="vendedor_id">
                    <option value="">Escolha o vendedor</option>
                    <?php foreach ($vendedoresAtivos as $v): ?>
                        <option value="<?= (int) $v['id'] ?>" <?= (int) $form['vendedor_id'] === (int) $v['id'] ? 'selected' : '' ?>><?= e($v['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= erro_campo($erros, 'vendedor_id') ?>
            </label>
            <label class="campo">Valor da meta (R$)
                <input name="valor_estipulado" value="<?= e($form['valor_estipulado']) ?>" placeholder="0,00" inputmode="decimal">
                <?= erro_campo($erros, 'valor_estipulado') ?>
            </label>
            <label class="campo">Início
                <input type="date" name="periodo_inicio" value="<?= e($form['periodo_inicio']) ?>">
                <?= erro_campo($erros, 'periodo_inicio') ?>
            </label>
            <label class="campo">Fim
                <input type="date" name="periodo_fim" value="<?= e($form['periodo_fim']) ?>">
                <?= erro_campo($erros, 'periodo_fim') ?>
            </label>
        </div>
        <div class="cabecalho-acoes">
            <button type="submit" class="botao"><?= $editandoId ? 'Salvar alterações' : 'Salvar meta' ?></button>
            <?php if ($editandoId): ?><a href="metas.php?mes=<?= $mes ?>" class="botao botao-contorno">Cancelar</a><?php endif; ?>
        </div>
    </form>
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
