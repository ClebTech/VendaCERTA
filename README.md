# VendaCerta - Sistema de Gestão Comercial

## Estrutura do Projeto
* `/database`: Scripts SQL para o banco de dados.
* `/backend`: API e lógica de negócio.
* `/frontend`: Código React da interface.

## Como rodar o Banco de Dados localmente
1. Instale o Docker Desktop na sua máquina.
2. Abra o terminal na raiz do projeto e rode: `docker-compose up -d`
3. O banco vai subir na porta 3306, e as tabelas serão criadas automaticamente.

**Credenciais do Banco:**
* Host: localhost
* Usuário: root
* Senha: root
* Database: vendacerta