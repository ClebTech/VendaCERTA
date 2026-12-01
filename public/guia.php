<?php
// Guia visual: mostra os componentes do sistema (botões, cartões, tabela, formulário...)
// para o grupo copiar o HTML na hora de montar as telas. Não faz parte do sistema final.

require __DIR__ . '/../includes/inicio.php';
exigir_login();

$titulo = 'Guia visual';
$menuAtivo = '';

$vendasExemplo = [
    ['#VD-1092', '2026-11-29 15:42:00', 'Mariana Costa', 'Pix', 189.9, 'Concluída'],
    ['#VD-1091', '2026-11-29 14:10:00', 'João Pereira', 'Crediário', 320, 'Pendente'],
    ['#VD-1089', '2026-11-28 17:30:00', 'Lucas Rocha', 'Dinheiro', 59.9, 'Cancelada'],
];

require __DIR__ . '/../includes/topo.php';
?>

<div class="cabecalho">
    <div>
        <h1>Guia visual</h1>
        <p>Componentes do VendaCerta para copiar nas telas</p>
    </div>
    <div class="cabecalho-acoes">
        <a href="#" class="botao botao-contorno">Botão contorno</a>
        <a href="#" class="botao"><?= icone('mais', 16) ?>Botão principal</a>
    </div>
</div>

<div class="alerta alerta-sucesso">Alerta de sucesso: venda registrada.</div>
<div class="alerta alerta-aviso">Alerta de aviso: estoque baixo.</div>
<div class="alerta alerta-erro">Alerta de erro: CPF já cadastrado.</div>

<div class="grade-indicadores">
    <div class="cartao indicador">
        <span class="indicador-titulo">Total vendido no mês</span>
        <span class="indicador-valor"><?= moeda(18430) ?></span>
        <span class="indicador-nota positivo">↑ 12% em relação ao mês anterior</span>
    </div>
    <div class="cartao indicador">
        <span class="indicador-titulo">A receber (crediário)</span>
        <span class="indicador-valor"><?= moeda(2150) ?></span>
        <span class="indicador-nota atencao">14 vendas pendentes</span>
    </div>
    <div class="cartao indicador">
        <span class="indicador-titulo">Meta da loja</span>
        <span class="indicador-valor">87%</span>
        <div class="progresso"><span style="width: 87%"></span></div>
    </div>
</div>

<div class="linha">
    <section class="cartao largo">
        <div class="cartao-topo">
            <h2>Tabela</h2>
            <a href="#">Ver todas</a>
        </div>
        <div class="tabela-rolagem">
            <table class="tabela">
                <thead>
                <tr><th>Nº</th><th>Data</th><th>Cliente</th><th>Pagamento</th><th>Valor</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($vendasExemplo as [$numero, $data, $cliente, $pagamento, $valor, $status]): ?>
                    <tr>
                        <td class="forte"><?= e($numero) ?></td>
                        <td class="suave"><?= data_br($data) ?></td>
                        <td>
                            <span class="avatar avatar-pequeno" aria-hidden="true"><?= e(iniciais($cliente)) ?></span>
                            <?= e($cliente) ?>
                        </td>
                        <td><?= e($pagamento) ?></td>
                        <td class="forte"><?= moeda($valor) ?></td>
                        <td><span class="selo <?= classe_status($status) ?>"><?= e($status) ?></span></td>
                        <td><a href="#">Editar</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="paginacao">
            <span>Mostrando 1–3 de 126</span>
            <div class="paginacao-botoes">
                <a href="#">Anterior</a><span class="atual" aria-current="page">1</span><a href="#">2</a><a href="#">Próxima</a>
            </div>
        </div>
    </section>

    <form class="cartao estreito formulario" method="post" action="#">
        <?= campo_csrf() ?>
        <h2>Formulário</h2>
        <label class="campo">Nome
            <input name="nome" placeholder="Nome completo">
        </label>
        <div class="grade-campos">
            <label class="campo">CPF
                <input name="cpf" placeholder="000.000.000-00">
            </label>
            <label class="campo">Categoria
                <select name="categoria"><option>Camisetas</option><option>Calças</option></select>
            </label>
        </div>
        <label class="campo">Descrição
            <textarea name="descricao" rows="3"></textarea>
            <span class="campo-ajuda">Texto de ajuda do campo.</span>
        </label>
        <label class="campo-check"><input type="checkbox" checked> Ativo</label>
        <span class="campo-erro">Mensagem de erro do campo.</span>
        <div class="cabecalho-acoes">
            <button type="button" class="botao">Salvar</button>
            <button type="button" class="botao botao-secundario">Secundário</button>
            <button type="button" class="botao botao-perigo">Excluir</button>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
