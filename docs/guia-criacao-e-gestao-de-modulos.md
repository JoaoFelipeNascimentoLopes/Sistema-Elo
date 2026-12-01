---
title: Guia de Criação e Gestão de Módulos
subtitle: Passo a Passo Completo para Criar Novos Módulos, Controlar Módulos Ativos por Cliente e Realizar Deploy Seguro em Produção
module: Arquitetura · Guia de Expansão Modular
system: Sistema Elo — Gerenciamento de Casas de Acolhimento
author: João Felipe
version: 1.0
date: 30/11/2026
toc_heading: Conteúdo do Guia
---

# 1. Visão Geral da Arquitetura Modular

O **Sistema Elo** foi projetado com **descoberta automática de módulos e telas** centralizada em `auth/access.php`. Isso permite que **um único código-fonte** atenda simultaneamente diferentes instituições, habilitando ou ocultando módulos específicos conforme o plano contratado (ou parceria) de cada cliente.

## 1.1 Como Funciona o Controle de Módulos por Cliente

O controle de módulos ativos é governado por duas funções em `auth/access.php` e por um arquivo local fora do Git (`config/modulos.php`):

| Componente | Papel na Arquitetura |
| --- | --- |
| `config/modulos.example.php` | Modelo versionado no Git documentando os slugs disponíveis |
| `config/modulos.php` | Arquivo **por cliente** (ignorado no `.gitignore`) que lista os módulos liberados naquela instância |
| `appEnabledModules()` | Lê `config/modulos.php`; se o arquivo não existir ou contiver `'*'`, libera todos os módulos (ideal para desenvolvimento local ou plano cortesia) |
| `appModuleEnabled($slug)` | Retorna `true` se o módulo está ativo (mantém `'geral'` sempre obrigatório) |
| `appPageCatalog()` | Filtra automaticamente módulos desativados do modal de módulos, da sidebar, dos Perfis de Acesso e da Matriz de Permissões |
| `appCanAccess()` e `appRequirePage()` | Bloqueiam acesso direto via URL (`HTTP 403`) a qualquer tela de módulo desativado — inclusive para o `admin-global` |

> **Regra do Núcleo Obrigatório:** o módulo `geral` nunca é desativado, pois concentra a autenticação, gestão de usuários, perfis de acesso, informações da instituição, configurações pessoais e trilha de auditoria.

## 1.2 Perfis de Configuração em `config/modulos.php`

No servidor de cada cliente, copie `config/modulos.example.php` para `config/modulos.php` e escolha o perfil adequado:

```php
<?php
// Exemplo 1 — Instituição em implantação inicial (apenas módulos prontos)
return [
    'geral',
    'gestao-acolhidos',
    'financeiro',
];
```

```php
<?php
// Exemplo 2 — Cliente Pacote Base (sem módulos extras)
return [
    'geral',
    'gestao-acolhidos',
];
```

```php
<?php
// Exemplo 3 — Instituição Parceira / Plano Fundador (todos os módulos)
return ['*'];
```

---

# 2. Passo a Passo: Criando um Novo Módulo do Zero

Usaremos como exemplo didático a criação de um módulo fictício chamado **Patrimônio e Manutenção** (slug: `patrimonio`). O mesmo roteiro se aplica integralmente a `atendimento`, `estoque` ou qualquer outro módulo futuro.

## 2.1 Etapa 1 — Definir o Slug e Criar a Estrutura de Pastas

Escolha um slug curto em letras minúsculas, sem acentos e usando hífen se houver mais de uma palavra (ex.: `patrimonio`, `atendimento`, `estoque`, `gestao-acolhidos`).

Crie as seguintes pastas no projeto:

```text
Sistema_Elo/
├── components/
│   └── patrimonio/
│       ├── navbar-patrimonio.php
│       └── sidebar-patrimonio.php
├── pages/
│   └── patrimonio/
│       ├── dashboard-patrimonio.php
│       ├── cadastros/
│       │   └── bens-patrimoniais.php
│       ├── movimentacoes/
│       │   └── ordens-servico.php
│       └── relatorios/
│           └── bens-patrimoniais.php
├── docs/
│   └── patrimonio/
└── db/
    └── migrations/
        └── 20270115_modulo_patrimonio.sql
```

## 2.2 Etapa 2 — Criar a Navbar e a Sidebar (3 Linhas Cada)

Como o sistema usa componentes unificados responsivos (`components/module-navbar.php` e `components/module-sidebar.php`), o novo módulo herda automaticamente **menu retrátil no celular/tablet**, **modal de troca de módulos**, **Tema Claro/Escuro**, **Alterar Senha** e **Informações da Instituição**:

### `components/patrimonio/navbar-patrimonio.php`

```php
<?php
$navbarModuleName = 'Patrimônio';
include __DIR__ . '/../module-navbar.php';
```

### `components/patrimonio/sidebar-patrimonio.php`

```php
<?php
$sidebarModuleKey = 'patrimonio';
include __DIR__ . '/../module-sidebar.php';
```

## 2.3 Etapa 3 — Registrar Nome, Ícone e Rótulos em `auth/access.php`

Abra `auth/access.php` na função `appPageCatalog()` e adicione o nome amigável, o ícone do **Phosphor Icons** e os títulos acentuados das páginas do módulo:

```php
$moduleNames = [
    // ... módulos existentes
    'patrimonio' => 'Patrimônio',
];

$moduleIcons = [
    // ... ícones existentes
    'patrimonio' => 'ph-armchair',
];

$pageNames = [
    // ... páginas existentes
    'patrimonio/dashboard-patrimonio.php' => 'Dashboard Patrimônio',
    'patrimonio/cadastros/bens-patrimoniais.php' => 'Bens Patrimoniais',
    'patrimonio/movimentacoes/ordens-servico.php' => 'Ordens de Serviço',
    'patrimonio/relatorios/bens-patrimoniais.php' => 'Bens Patrimoniais',
];
```

Caso o módulo possua páginas auxiliares de impressão/PDF (como etiquetas ou recibos) que **não** devem aparecer no menu lateral, adicione o caminho delas na verificação de `mostrarNoMenu = false` dentro de `appPageCatalog()`.

Adicione também o slug comentado em `config/modulos.example.php` para documentar que o novo módulo existe.

## 2.4 Etapa 4 — Modelar o Banco de Dados (Migration + `schema.sql`)

Para manter compatibilidade entre **Windows (XAMPP)** e **Linux (Ubuntu Server / hospedagens)** e permitir atualizações seguras em clientes já em produção:

1. **Crie uma migration incremental** em `db/migrations/AAAAMMDD_modulo_patrimonio.sql` usando sempre `CREATE TABLE IF NOT EXISTS`.
2. **Use estritamente CamelCase** nos nomes das tabelas (`tbBemPatrimonial`, `tbOrdemServico`) — idêntico nas queries PHP e no SQL — para nunca falhar no MySQL em Linux.
3. **Padrão obrigatório das tabelas:** `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`, chaves estrangeiras explícitas e colunas de auditoria (`idUsuarioCriacao`, `idUsuarioAlteracao`, `criadoEm`, `atualizadoEm`).
4. **Replique o DDL no final de `db/schema.sql`** para que instalações zeradas via `php db/setup.php` já nasçam com o novo módulo completo.

```sql
CREATE TABLE IF NOT EXISTS tbBemPatrimonial (
    idBem INT UNSIGNED NOT NULL AUTO_INCREMENT,
    codigoTombamento VARCHAR(40) NOT NULL,
    descricao VARCHAR(180) NOT NULL,
    estadoConservacao ENUM('Novo','Bom','Regular','Inservível')
        NOT NULL DEFAULT 'Bom',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idBem),
    UNIQUE KEY uk_tbBemPatrimonial_tombamento (codigoTombamento),
    CONSTRAINT fk_tbBemPatrimonial_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 2.5 Etapa 5 — Programar as Telas Seguindo o Padrão do Sistema Elo

Toda tela PHP dentro de `pages/<slug>/` deve seguir os padrões obrigatórios do projeto:

1. **Segurança no topo do arquivo:** exigir a chave correspondente com `$usuarioAtual = appRequirePage('patrimonio.cadastros/bens-patrimoniais');` e chamar `appValidateCsrf();` em todo bloco `if ($_SERVER['REQUEST_METHOD'] === 'POST')`.
2. **Escape e links com `tabToken`:** escapar qualquer texto exibido com `appEscape(...)`, envolver links internos em `appTabUrl(...)` e nunca usar `target="_blank"` em links internos.
3. **Layout padrão responsivo:** incluir `navbar-<slug>.php`, `sidebar-<slug>.php`, `<main class="min-w-0 flex-1 overflow-y-auto bg-gray-50 p-4 md:p-6">`, `components/tabs-pesquisa-manutencao.php`, `components/toast.php` e `assets/js/app.js`.
4. **Pesquisa e paginação automática:** basta colocar `data-filter-input="idDoTbody"` no campo `<input type="search">` da aba Pesquisa para ganhar busca sem acentos e paginação (`10 / 25 / 50 / 100`) automaticamente via `app.js`.
5. **Auditoria global:** qualquer `POST` validado com `appValidateCsrf()` já é capturado automaticamente pelo motor de auditoria; para descrições mais ricas, chame `appRegistrarAuditoria('patrimonio', 'criar', ...)` explicitamente.
6. **Desacoplamento entre módulos:** sempre que uma tela de um módulo interagir opcionalmente com outro módulo (ex.: vincular um bem patrimonial a um Quarto de `gestao-acolhidos` ou a um Fornecedor de `financeiro`), proteja o bloco com `if (appModuleEnabled('gestao-acolhidos'))`!

### Criando Relatórios Configuráveis em Minutos

Para relatórios PDF em `pages/patrimonio/relatorios/`, reutilize o motor compartilhado `components/gestao-acolhidos/relatorio-engine.php` configurando apenas `$reportConfig` (incluindo `'module' => 'patrimonio'`, `'navbar'` e `'sidebar'` apontando para os componentes do novo módulo).

## 2.6 Etapa 6 — Validar e Documentar Antes de Publicar

Antes de liberar o módulo em produção, execute este checklist:

1. **Sintaxe PHP:** rode `php -l` em todos os arquivos novos e modificados.
2. **Case-sensitivity Linux:** confira se todos os nomes `tb...` no PHP correspondem exatamente ao `schema.sql`.
3. **Responsividade e Tema Escuro:** teste no DevTools (375px celular, 768px tablet e desktop) nos temas Claro e Escuro.
4. **Documentação do módulo:** crie `docs/<slug>/manual-modulo-<slug>.md` e `documentacao-tecnica-<slug>.md` e gere os PDFs com GD habilitado para embutir o logotipo oficial:

```bash
php -d extension=gd docs/gerar-pdf.php docs/patrimonio/manual-modulo-patrimonio.md
php -d extension=gd docs/gerar-pdf.php docs/patrimonio/documentacao-tecnica-patrimonio.md
```

---

# 3. Passo a Passo: Subindo e Ativando o Módulo em um Cliente Específico

## 3.1 Cenário A — Módulo Já Existe no Servidor (Cliente Contratou Módulo Extra)

Quando o código e as tabelas já estão no servidor do cliente e você apenas precisa liberar o módulo contratado:

1. Conecte-se ao servidor do cliente (SSH no Ubuntu Server ou Gerenciador de Arquivos no cPanel/hPanel).
2. Edite `config/modulos.php` acrescentando o slug do módulo contratado:

```bash
sudo nano /var/www/santadulce/config/modulos.php
```

```php
<?php
return [
    'geral',
    'gestao-acolhidos',
    'financeiro',
    'patrimonio', // <-- módulo liberado
];
```

3. Salve o arquivo. No próximo carregamento de página, o módulo já aparece para o `admin-global` no modal **Trocar Módulo** e em **Geral → Cadastros → Perfis de Acesso**, pronto para ser distribuído aos perfis da equipe.

## 3.2 Cenário B — Subir um Módulo Recém-Desenvolvido para Produção (Ubuntu Server)

Sempre que você lançar um módulo novo (ou atualização com novas tabelas/colunas) para um cliente que já está com dados reais em produção, siga estes **6 passos obrigatórios**:

### 1. Faça Backup Completo Antes de Mexer em Nada

```bash
# Backup do banco MySQL sem travar a operação (InnoDB)
mysqldump -u user_santadulce -p --single-transaction --routines \
  --triggers --hex-blob db_santadulce > ~/backup_$(date +%F_%H-%M).sql

# Backup dos arquivos enviados (fotos, documentos e comprovantes)
tar -czf ~/backup_uploads_$(date +%F_%H-%M).tar.gz /var/www/santadulce/uploads
```

### 2. Atualize o Código Sem Sobrescrever Configurações Locais

- **Se o servidor usa Git (recomendado):**
  ```bash
  cd /var/www/santadulce
  git pull origin main
  ```
  Como `config/modulos.php`, `uploads/` e `logs/` estão no `.gitignore`, eles permanecem 100% preservados. *(Caso tenha editado `db/conexao.php` diretamente, verifique com `git status` antes do `pull` ou utilize `db/conexao.local.php`.)*
- **Se o servidor usa `scp` / FTP:** envie apenas as pastas atualizadas (`auth/`, `assets/`, `components/`, `pages/`, `db/migrations/`), **nunca** sobrescrevendo `db/conexao.php`, `config/modulos.php`, `uploads/` nem `logs/`.

### 3. Aplique Somente a Migration Nova no Banco de Dados

```bash
mysql -u user_santadulce -p db_santadulce < /var/www/santadulce/db/migrations/20270115_modulo_patrimonio.sql
```

*(Em hospedagens sem SSH, basta colar o conteúdo do arquivo da migration na aba **SQL** do phpMyAdmin — nunca reimporte o banco inteiro por cima dos dados reais!)*

### 4. Ajuste Permissões se o Módulo Criar Nova Pasta de Uploads

```bash
sudo chown -R www-data:www-data /var/www/santadulce/uploads /var/www/santadulce/logs
sudo chmod -R 775 /var/www/santadulce/uploads /var/www/santadulce/logs
```

### 5. Ative o Módulo Apenas nos Clientes Autorizados

Edite `/var/www/santadulce/config/modulos.php` e inclua o slug do novo módulo (caso o cliente não utilize `['*']`). Clientes que **não** contrataram esse módulo continuam sem vê-lo, mesmo recebendo as correções gerais do código.

### 6. Teste Rápido (*Smoke Test*) e Liberação de Perfis

1. Acesse o sistema no navegador como `admin-global`.
2. Abra o modal **Trocar Módulo**, entre no novo módulo e cadastre/exclua um registro de teste.
3. Confirme que os dados antigos dos outros módulos abriram normalmente.
4. Em **Geral → Perfis de Acesso**, marque as telas do novo módulo para os perfis da equipe que irão utilizá-lo.

---

# 4. Evolução Futura para Licenciamento Comercial (SaaS)

Quando o **Sistema Elo** passar a atender diversos clientes comerciais, toda a infraestrutura de controle já estará pronta em `auth/access.php`. Para evoluir do arquivo local `config/modulos.php` para um modelo comercial automatizado:

1. **Chave de Licença Assinada (Ed25519 / OpenSSL):** substitua a leitura de `config/modulos.php` dentro de `appEnabledModules()` pela leitura e verificação criptográfica de uma licença assinada contendo `{cliente, modulos, limiteUsuarios, expiraEm, cortesia}` — impedindo que o cliente altere os módulos por conta própria.
2. **Multi-Instância por Subdomínio em 1 VPS:** mantenha um único diretório de código servindo subdomínios (`cliente1.sistemaelo.com.br`, `cliente2.sistemaelo.com.br`), selecionando banco, pasta `uploads/<cliente>/` e licença conforme o domínio acessado (isolamento total de dados para conformidade com a LGPD).
3. **Plano Fundador / Cortesia:** instituições parceiras (como a casa de acolhimento beneficiária do TCC) mantêm licença vitalícia com `"cortesia": true` e `"modulos": ["*"]`, recebendo todos os módulos novos sem custo.
