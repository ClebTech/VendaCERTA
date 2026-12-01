# VendaCerta - Sistema de Gestão Comercial para lojas de roupa

Sistema web feito em **PHP puro + MySQL**, com HTML, CSS e um pouco de JavaScript, sem frameworks.

## Estrutura do projeto
* `/public`: páginas do sistema (é a pasta que o navegador acessa), com `css/` e `js/`.
* `/includes`: arquivos reaproveitados pelas páginas (conexão com o banco, login, menu lateral).
* `/database`: script SQL que cria as tabelas (`init.sql`).
* `/docker`: configuração do container do PHP + Apache.

## Como rodar localmente
1. Instale o Docker Desktop na sua máquina.
2. Abra o terminal na raiz do projeto e rode: `docker compose up -d --build`
3. Acesse **http://localhost:8080** no navegador.
   Se aparecer "Conectado ao banco" com 8 tabelas, está tudo certo.

O código fica ligado ao container: salvou um arquivo, é só recarregar a página.

**Usuários de teste** (criados pelo `database/seed.sql`):
* `admin@vendacerta.com` / `admin123`: administrador da plataforma
* `clebson@lojaexemplo.com` / `123456`: administrador da loja
* `allana@lojaexemplo.com` / `123456`: vendedora
* `rafael@lojaexemplo.com` / `123456`: vendedor inativo (para testar o bloqueio)

**Dados de demonstração** (vendas dos últimos 6 meses, ~50 produtos, 40 clientes, metas e uma segunda loja):
`docker exec vendacerta_app php database/popular.php`
Roda uma vez por banco; as datas são sempre relativas ao dia em que você rodar. Cria também
`gabriela@` e `bruno@lojaexemplo.com` (vendedores), `ana@boutiquemodelo.com` (admin da outra loja) e
`carla@boutiquemodelo.com`, todos com a senha `123456`.

**Alterou o `database/init.sql`?** O MySQL só roda esse script na primeira vez.
Para recriar o banco do zero (apaga os dados de teste): `docker compose down -v` e depois `docker compose up -d --build`.

**Credenciais do Banco:**
* Host: localhost (de dentro do container do PHP o host é `db`)
* Porta: 3307 (no seu computador; dentro do Docker continua 3306)
* Usuário: root
* Senha: root
* Database: vendacerta
