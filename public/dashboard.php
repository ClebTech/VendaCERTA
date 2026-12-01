<?php
// Dashboard (UC02 - Consultar dashboard).
// Administrador vê a loja inteira; vendedor vê apenas os próprios números.
// Vendas canceladas nunca entram nas contas.

require __DIR__ . '/../includes/inicio.php';
$eu = exigir_login(['administrador', 'vendedor']);
$lojaId = empresa_id();
$ehAdmin = $eu['perfil'] === 'administrador';

$mesesCurtos = ['', 'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
$mesesLongos = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

$inicioMes = date('Y-m-01');
$fimMes = date('Y-m-t');
$inicioMesPassado = date('Y-m-01', strtotime('first day of last month'));
$fimMesPassado = date('Y-m-t', strtotime('last day of last month'));

// Filtro comum: vendas da loja (e só do vendedor logado, se for vendedor), sem canceladas
$escopo = "v.empresa_id = ? AND v.status <> 'Cancelada'";
$escopoParams = [$lojaId];
if (!$ehAdmin) {
    $escopo .= ' AND ve.usuario_id = ?';
    $escopoParams[] = $eu['id'];
}
$joins = 'FROM venda v JOIN vendedor ve ON ve.id = v.vendedor_id';

/** Total vendido e número de vendas entre duas datas (inclusive). */
function resumo_periodo(string $de, string $ate, string $escopo, array $params, string $joins): array
{
    $sql = db()->prepare("SELECT COALESCE(SUM(v.valor_total), 0) AS total, COUNT(*) AS quantidade
                          $joins WHERE $escopo AND DATE(v.data_venda) BETWEEN ? AND ?");
    $sql->execute([...$params, $de, $ate]);
    return $sql->fetch();
}

/** "+12% em relação ao mês anterior" (ou null se não há base de comparação). */
function variacao(float $atual, float $anterior): ?array
{
    if ($anterior <= 0) {
        return null;
    }
    $pct = (int) round(($atual - $anterior) / $anterior * 100);
    return ['texto' => ($pct >= 0 ? '↑ ' : '↓ ') . abs($pct) . '% em relação ao mês anterior', 'positivo' => $pct >= 0];
}

// ---------- Indicadores do mês ----------
$mesAtual = resumo_periodo($inicioMes, $fimMes, $escopo, $escopoParams, $joins);
$mesPassado = resumo_periodo($inicioMesPassado, $fimMesPassado, $escopo, $escopoParams, $joins);
$variacaoTotal = variacao((float) $mesAtual['total'], (float) $mesPassado['total']);
$variacaoQtd = variacao((float) $mesAtual['quantidade'], (float) $mesPassado['quantidade']);

// Meta do mês: metas que cruzam o mês atual (da loja toda, ou só a do vendedor)
$sql = db()->prepare(
    "SELECT m.valor_estipulado,
            (SELECT COALESCE(SUM(v.valor_total), 0) FROM venda v
             WHERE v.vendedor_id = m.vendedor_id AND v.status <> 'Cancelada'
               AND DATE(v.data_venda) BETWEEN m.periodo_inicio AND m.periodo_fim) AS realizado
     FROM meta m JOIN vendedor ve ON ve.id = m.vendedor_id
     WHERE m.empresa_id = ? AND m.periodo_inicio <= ? AND m.periodo_fim >= ?" . ($ehAdmin ? '' : ' AND ve.usuario_id = ?')
);
$sql->execute($ehAdmin ? [$lojaId, $fimMes, $inicioMes] : [$lojaId, $fimMes, $inicioMes, $eu['id']]);
$metasMes = $sql->fetchAll();
$totalMeta = array_sum(array_column($metasMes, 'valor_estipulado'));
$totalRealizadoMeta = array_sum(array_column($metasMes, 'realizado'));
$pctMeta = $totalMeta > 0 ? (int) round($totalRealizadoMeta / $totalMeta * 100) : null;

// A receber no crediário (saldo das vendas pendentes, de qualquer data)
$sql = db()->prepare("SELECT COALESCE(SUM(v.valor_total - v.valor_entrada), 0) AS saldo, COUNT(*) AS quantidade
                      $joins WHERE " . str_replace("v.status <> 'Cancelada'", "v.status = 'Pendente'", $escopo));
$sql->execute($escopoParams);
$aReceber = $sql->fetch();

// ---------- Gráfico: últimos 6 meses ----------
$grafico = [];
for ($i = 5; $i >= 0; $i--) {
    $primeiroDia = date('Y-m-01', strtotime("first day of -$i month"));
    $ultimoDia = date('Y-m-t', strtotime($primeiroDia));
    $grafico[] = [
        'rotulo' => $mesesCurtos[(int) date('n', strtotime($primeiroDia))],
        'total' => (float) resumo_periodo($primeiroDia, $ultimoDia, $escopo, $escopoParams, $joins)['total'],
    ];
}
$maiorValor = max(array_column($grafico, 'total')) ?: 1;
$larguraGrafico = 600;
$alturaUtil = 160; // altura da área das linhas (o resto é para os rótulos)
$pontos = [];
foreach ($grafico as $i => $mes) {
    $x = 40 + $i * (($larguraGrafico - 80) / 5);
    $y = 20 + $alturaUtil - ($mes['total'] / $maiorValor) * $alturaUtil;
    $pontos[] = ['x' => round($x), 'y' => round($y), 'rotulo' => $mes['rotulo'], 'total' => $mes['total']];
}
$descricaoGrafico = implode(', ', array_map(fn ($p) => $p['rotulo'] . ' ' . moeda($p['total']), $pontos));

// ---------- Top 5 peças do mês (por valor vendido) ----------
$sql = db()->prepare(
    "SELECT p.nome, p.tamanho, SUM(i.quantidade) AS quantidade, SUM(i.subtotal) AS total
     FROM item_venda i
     JOIN venda v ON v.id = i.venda_id
     JOIN vendedor ve ON ve.id = v.vendedor_id
     JOIN produto p ON p.id = i.produto_id
     WHERE $escopo AND DATE(v.data_venda) BETWEEN ? AND ?
     GROUP BY p.id, p.nome, p.tamanho
     ORDER BY total DESC
     LIMIT 5"
);
$sql->execute([...$escopoParams, $inicioMes, $fimMes]);
$topPecas = $sql->fetchAll();
$maiorPeca = $topPecas ? (float) $topPecas[0]['total'] : 1;

// ---------- Ranking de vendedores (administrador) / últimas vendas (vendedor) ----------
if ($ehAdmin) {
    $sql = db()->prepare(
        "SELECT ve.nome,
                COALESCE(SUM(v.valor_total), 0) AS total,
                COUNT(v.id) AS quantidade,
                (SELECT m.valor_estipulado FROM meta m
                 WHERE m.vendedor_id = ve.id AND m.periodo_inicio <= ? AND m.periodo_fim >= ?
                 ORDER BY m.id DESC LIMIT 1) AS meta
         FROM vendedor ve
         LEFT JOIN venda v ON v.vendedor_id = ve.id AND v.status <> 'Cancelada' AND DATE(v.data_venda) BETWEEN ? AND ?
         WHERE ve.empresa_id = ? AND ve.status = 1
         GROUP BY ve.id, ve.nome
         ORDER BY total DESC
         LIMIT 5"
    );
    $sql->execute([$fimMes, $inicioMes, $inicioMes, $fimMes, $lojaId]);
    $ranking = $sql->fetchAll();

    $sql = db()->prepare('SELECT COUNT(*) FROM produto WHERE empresa_id = ? AND status = 1 AND estoque <= 3');
    $sql->execute([$lojaId]);
    $estoqueBaixo = (int) $sql->fetchColumn();
} else {
    $sql = db()->prepare(
        "SELECT v.id, v.data_venda, v.valor_total, v.status, c.nome AS cliente
         FROM venda v JOIN vendedor ve ON ve.id = v.vendedor_id JOIN cliente c ON c.id = v.cliente_id
         WHERE v.empresa_id = ? AND ve.usuario_id = ?
         ORDER BY v.data_venda DESC, v.id DESC LIMIT 5"
    );
    $sql->execute([$lojaId, $eu['id']]);
    $ultimasVendas = $sql->fetchAll();
}

$titulo = 'Dashboard';
$menuAtivo = 'dashboard';
require __DIR__ . '/../includes/topo.php';
?>

<div class="cabecalho">
    <div>
        <h1>Dashboard</h1>
        <p>
            <?= $ehAdmin ? 'Visão geral do desempenho comercial da loja' : 'Olá, ' . e(explode(' ', $eu['nome'])[0]) . '! Estes são os seus números' ?>
            · <?= e($mesesLongos[(int) date('n')] . ' de ' . date('Y')) ?>
        </p>
    </div>
    <div class="cabecalho-acoes">
        <a href="venda_nova.php" class="botao"><?= icone('mais', 16) ?>Nova venda</a>
    </div>
</div>

<?php if ($ehAdmin && $estoqueBaixo > 0): ?>
    <div class="alerta alerta-aviso">
        <?= $estoqueBaixo ?> peça(s) com estoque baixo (3 unidades ou menos).
        <a href="produtos.php?situacao=estoque_baixo">Ver produtos</a>
    </div>
<?php endif; ?>

<div class="grade-indicadores">
    <div class="cartao indicador">
        <span class="indicador-titulo">Total vendido no mês</span>
        <span class="indicador-valor"><?= moeda($mesAtual['total']) ?></span>
        <?php if ($variacaoTotal): ?>
            <span class="indicador-nota <?= $variacaoTotal['positivo'] ? 'positivo' : 'negativo' ?>"><?= e($variacaoTotal['texto']) ?></span>
        <?php else: ?>
            <span class="indicador-nota">sem vendas no mês anterior para comparar</span>
        <?php endif; ?>
    </div>
    <div class="cartao indicador">
        <span class="indicador-titulo"><?= $ehAdmin ? 'Meta da loja atingida' : 'Sua meta atingida' ?></span>
        <?php if ($pctMeta === null): ?>
            <span class="indicador-valor">—</span>
            <span class="indicador-nota"><?= $ehAdmin ? '<a href="metas.php">Cadastrar metas do mês</a>' : 'nenhuma meta cadastrada no mês' ?></span>
        <?php else: ?>
            <span class="indicador-valor"><?= $pctMeta ?>%</span>
            <div class="progresso"><span class="<?= $pctMeta >= 100 ? 'batida' : '' ?>" style="width: <?= min($pctMeta, 100) ?>%"></span></div>
            <span class="indicador-nota"><?= $totalRealizadoMeta >= $totalMeta ? 'meta batida!' : 'faltam ' . moeda($totalMeta - $totalRealizadoMeta) ?></span>
        <?php endif; ?>
    </div>
    <div class="cartao indicador">
        <span class="indicador-titulo">Vendas realizadas</span>
        <span class="indicador-valor"><?= (int) $mesAtual['quantidade'] ?></span>
        <span class="indicador-nota">
            ticket médio <?= moeda($mesAtual['quantidade'] ? $mesAtual['total'] / $mesAtual['quantidade'] : 0) ?>
        </span>
    </div>
    <div class="cartao indicador">
        <span class="indicador-titulo">A receber (crediário)</span>
        <span class="indicador-valor"><?= moeda($aReceber['saldo']) ?></span>
        <span class="indicador-nota atencao"><?= (int) $aReceber['quantidade'] ?> venda(s) pendente(s)</span>
    </div>
</div>

<div class="linha">
    <section class="cartao largo">
        <div class="cartao-topo">
            <h2>Evolução de vendas (últimos 6 meses)</h2>
            <span class="legenda"><span class="ponto"></span>Total vendido</span>
        </div>
        <svg class="grafico-linha" viewBox="0 0 <?= $larguraGrafico ?> 210" role="img" aria-label="Gráfico de vendas por mês: <?= e($descricaoGrafico) ?>">
            <?php foreach ([20, 100, 180] as $yGuia): ?>
                <line x1="20" x2="<?= $larguraGrafico - 20 ?>" y1="<?= $yGuia ?>" y2="<?= $yGuia ?>" class="guia"></line>
            <?php endforeach; ?>
            <polyline points="<?= implode(' ', array_map(fn ($p) => $p['x'] . ',' . $p['y'], $pontos)) ?>" class="linha-grafico"></polyline>
            <?php foreach ($pontos as $p): ?>
                <circle cx="<?= $p['x'] ?>" cy="<?= $p['y'] ?>" r="5" class="ponto-grafico"><title><?= e($p['rotulo'] . ': ' . moeda($p['total'])) ?></title></circle>
                <text x="<?= $p['x'] ?>" y="204" class="rotulo-grafico"><?= e($p['rotulo']) ?></text>
            <?php endforeach; ?>
        </svg>
    </section>

    <section class="cartao estreito">
        <h2>Top 5 peças do mês</h2>
        <?php foreach ($topPecas as $peca): ?>
            <div class="formulario" style="gap: 6px">
                <div class="linha-total">
                    <strong style="font-size: 13px"><?= e($peca['nome'] . ($peca['tamanho'] ? ' · ' . $peca['tamanho'] : '')) ?></strong>
                    <span class="suave" style="font-size: 13px"><?= moeda($peca['total']) ?></span>
                </div>
                <div class="progresso"><span style="width: <?= round($peca['total'] / $maiorPeca * 100) ?>%"></span></div>
            </div>
        <?php endforeach; ?>
        <?php if (!$topPecas): ?>
            <p class="suave" style="margin: 0">Nenhuma peça vendida neste mês ainda.</p>
        <?php endif; ?>
    </section>
</div>

<?php if ($ehAdmin): ?>
    <section class="cartao">
        <div class="cartao-topo">
            <h2>Ranking de vendedores</h2>
            <a href="vendedores.php">Ver todos</a>
        </div>
        <div class="tabela-rolagem">
            <table class="tabela">
                <thead><tr><th>#</th><th>Vendedor</th><th>Total vendido</th><th class="centro">Vendas</th><th>% da meta</th><th style="width: 28%">Desempenho</th></tr></thead>
                <tbody>
                <?php foreach ($ranking as $posicao => $r): ?>
                    <?php $pct = $r['meta'] > 0 ? (int) round($r['total'] / $r['meta'] * 100) : null; ?>
                    <tr>
                        <td class="suave"><?= $posicao + 1 ?></td>
                        <td><div class="pessoa"><span class="avatar avatar-pequeno" aria-hidden="true"><?= e(iniciais($r['nome'])) ?></span><strong><?= e($r['nome']) ?></strong></div></td>
                        <td class="forte"><?= moeda($r['total']) ?></td>
                        <td class="centro suave"><?= (int) $r['quantidade'] ?></td>
                        <td class="forte <?= $pct !== null && $pct >= 100 ? 'texto-sucesso' : 'texto-destaque' ?>"><?= $pct === null ? '<span class="suave">sem meta</span>' : $pct . '%' ?></td>
                        <td><div class="progresso"><span class="<?= $pct >= 100 ? 'batida' : '' ?>" style="width: <?= min((int) $pct, 100) ?>%"></span></div></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$ranking): ?>
                    <tr><td colspan="6" class="tabela-vazia">Nenhum vendedor ativo.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php else: ?>
    <section class="cartao">
        <div class="cartao-topo">
            <h2>Suas últimas vendas</h2>
            <a href="vendas.php">Ver todas</a>
        </div>
        <div class="tabela-rolagem">
            <table class="tabela">
                <thead><tr><th>Nº</th><th>Data</th><th>Cliente</th><th>Valor</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($ultimasVendas as $v): ?>
                    <tr>
                        <td class="forte"><a href="venda.php?id=<?= (int) $v['id'] ?>"><?= numero_venda((int) $v['id']) ?></a></td>
                        <td class="suave"><?= data_br($v['data_venda'], true) ?></td>
                        <td><?= e($v['cliente']) ?></td>
                        <td class="forte"><?= moeda($v['valor_total']) ?></td>
                        <td><span class="selo <?= classe_status($v['status']) ?>"><?= e($v['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$ultimasVendas): ?>
                    <tr><td colspan="5" class="tabela-vazia">Você ainda não registrou vendas.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
