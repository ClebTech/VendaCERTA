// Tela "Nova venda": monta a lista de peças e calcula total e saldo enquanto o usuário escolhe.
// Os dados PRODUTOS e ITENS_INICIAIS vêm do PHP (venda_nova.php).
// Importante: o servidor recalcula tudo ao salvar; esta conta é só para mostrar na tela.

(function () {
    const produtos = {};
    PRODUTOS.forEach(function (p) { produtos[p.id] = p; });

    const corpo = document.getElementById('itens-venda');
    const linhaVazia = document.getElementById('sem-itens');
    const escolhaProduto = document.getElementById('escolha-produto');
    const escolhaQuantidade = document.getElementById('escolha-quantidade');
    const aviso = document.getElementById('aviso-item');
    const areaCrediario = document.getElementById('area-crediario');
    const campoEntrada = document.getElementById('valor-entrada');

    function moeda(valor) {
        return valor.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    }

    // "1.234,50" ou "1234.50" → 1234.5 (mesma regra do PHP)
    function paraNumero(texto) {
        texto = (texto || '').replace(/R\$|\s/g, '');
        if (texto.indexOf(',') >= 0) {
            texto = texto.replace(/\./g, '').replace(',', '.');
        }
        const numero = parseFloat(texto);
        return isNaN(numero) ? 0 : numero;
    }

    function mostrarAviso(texto) {
        aviso.textContent = texto;
        aviso.hidden = !texto;
    }

    function linhaDoProduto(id) {
        return corpo.querySelector('tr[data-produto="' + id + '"]');
    }

    function celula(texto, classe) {
        const td = document.createElement('td');
        td.textContent = texto;
        if (classe) td.className = classe;
        return td;
    }

    function adicionarItem(id, quantidade) {
        const produto = produtos[id];
        if (!produto) return;

        const existente = linhaDoProduto(id);
        if (existente) {
            // Mesmo produto de novo: soma na quantidade da linha que já existe
            const campo = existente.querySelector('input[name="quantidade[]"]');
            const novaQuantidade = (parseInt(campo.value, 10) || 0) + quantidade;
            campo.value = Math.min(produto.estoque, novaQuantidade);
            atualizarTotais();
            if (novaQuantidade > produto.estoque) {
                mostrarAviso('Estoque insuficiente para “' + produto.nome + '” (disponível: ' + produto.estoque + ').');
            }
            return;
        }

        const tr = document.createElement('tr');
        tr.dataset.produto = id;

        const nome = celula(produto.nome, 'forte');
        const oculto = document.createElement('input');
        oculto.type = 'hidden';
        oculto.name = 'produto_id[]';
        oculto.value = id;
        nome.appendChild(oculto);
        tr.appendChild(nome);

        tr.appendChild(celula(produto.tamanho || '—'));

        const tdQtd = document.createElement('td');
        tdQtd.className = 'centro';
        const qtd = document.createElement('input');
        qtd.type = 'number';
        qtd.name = 'quantidade[]';
        qtd.min = 1;
        qtd.max = produto.estoque;
        qtd.value = quantidade;
        qtd.className = 'entrada entrada-qtd';
        qtd.setAttribute('aria-label', 'Quantidade de ' + produto.nome);
        qtd.addEventListener('input', atualizarTotais);
        tdQtd.appendChild(qtd);
        tr.appendChild(tdQtd);

        tr.appendChild(celula(moeda(produto.preco)));
        tr.appendChild(celula('', 'forte subtotal'));

        const tdRemover = document.createElement('td');
        const remover = document.createElement('button');
        remover.type = 'button';
        remover.className = 'botao-link perigo';
        remover.textContent = 'Remover';
        remover.addEventListener('click', function () {
            tr.remove();
            atualizarTotais();
        });
        tdRemover.appendChild(remover);
        tr.appendChild(tdRemover);

        corpo.appendChild(tr);
        atualizarTotais();
    }

    function formaEscolhida() {
        const marcada = document.querySelector('input[name="tipo_pagamento"]:checked');
        return marcada ? marcada.value : '';
    }

    function atualizarTotais() {
        let total = 0;
        let pecas = 0;
        let alerta = '';

        corpo.querySelectorAll('tr[data-produto]').forEach(function (tr) {
            const produto = produtos[tr.dataset.produto];
            const quantidade = parseInt(tr.querySelector('input[name="quantidade[]"]').value, 10) || 0;
            if (quantidade > produto.estoque) {
                alerta = 'Estoque insuficiente para “' + produto.nome + '” (disponível: ' + produto.estoque + ').';
            }
            const subtotal = quantidade * produto.preco;
            tr.querySelector('.subtotal').textContent = moeda(subtotal);
            total += subtotal;
            pecas += quantidade;
        });

        linhaVazia.hidden = corpo.querySelectorAll('tr[data-produto]').length > 0;
        document.getElementById('total').textContent = moeda(total);
        document.getElementById('qtd-pecas').textContent = '(' + pecas + (pecas === 1 ? ' peça)' : ' peças)');

        const crediario = formaEscolhida() === 'Crediário';
        areaCrediario.hidden = !crediario;
        if (crediario) {
            const saldo = Math.max(0, total - paraNumero(campoEntrada.value));
            document.getElementById('saldo').textContent = moeda(saldo);
        }

        mostrarAviso(alerta);
    }

    document.getElementById('botao-adicionar').addEventListener('click', function () {
        const id = escolhaProduto.value;
        const quantidade = parseInt(escolhaQuantidade.value, 10) || 0;
        if (!id) {
            mostrarAviso('Selecione um produto para adicionar.');
            return;
        }
        if (quantidade < 1) {
            mostrarAviso('Informe uma quantidade de 1 ou mais.');
            return;
        }
        if (quantidade > produtos[id].estoque) {
            mostrarAviso('Estoque insuficiente para “' + produtos[id].nome + '” (disponível: ' + produtos[id].estoque + ').');
            return;
        }
        adicionarItem(id, quantidade);
        escolhaProduto.value = '';
        escolhaQuantidade.value = 1;
        escolhaProduto.focus();
    });

    document.querySelectorAll('input[name="tipo_pagamento"]').forEach(function (opcao) {
        opcao.addEventListener('change', atualizarTotais);
    });
    campoEntrada.addEventListener('input', atualizarTotais);

    // Quando a tela volta com erro, remonta as peças que já tinham sido escolhidas
    ITENS_INICIAIS.forEach(function (item) { adicionarItem(String(item.id), item.quantidade); });
    atualizarTotais();
})();
