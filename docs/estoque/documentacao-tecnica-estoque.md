---
title: Documentação Técnica — Módulo Estoque
subtitle: Arquitetura, Modelagem das 10 Tabelas, Conversão de Embalagens, Motor Transacional FEFO, Etiquetas Térmicas, Inventário, Lista de Reposição e Relatórios Dompdf
module: Módulo Estoque · Guia do Desenvolvedor
system: Sistema Elo — Gerenciamento de Casas de Acolhimento
author: João Felipe
version: 1.0
date: 02/12/2026
toc_heading: Conteúdo da Documentação Técnica
---

# 1. Arquitetura Geral do Módulo Estoque

Esta documentação descreve a implementação técnica completa do **Módulo Estoque** do **Sistema Elo**: inventário de arquivos, chaves RBAC, modelagem relacional das **10 tabelas** (`InnoDB`, `utf8mb4_unicode_ci`), migrações incrementais (`db/migrate.php`), componente global de combobox pesquisável (`components/searchable-combobox.php` + `assets/js/searchable-combobox.js`), conversão de unidade de embalagem × unidade de consumo, motor transacional com bloqueio pessimista (`SELECT ... FOR UPDATE`), algoritmo **FEFO** (*First Expired, First Out*), geração de comprovantes/etiquetas térmicas e relatórios executivos via **Dompdf (`^3.1`)**.

A stack segue o padrão server-rendered monolítico do projeto: **PHP 8.1+ com PDO**, **MySQL/MariaDB**, **Tailwind CSS (CDN + `tailwind-config.js`)**, **Phosphor Icons**, **JavaScript Vanilla (ES6+)** e **Dompdf**.

## 1.1 Mapa Completo de Arquivos do Módulo

| Caminho do Arquivo | Camada e Responsabilidade | Chave RBAC (`appRequirePage`) |
| --- | --- | --- |
| `pages/estoque/dashboard-estoque.php` | Dashboard executivo: 5 KPIs, gráfico 6 meses, alertas FEFO, prioridades de reposição, cobertura por categoria, listas abertas e último balanço | `estoque.dashboard-estoque` |
| `pages/estoque/cadastros/categoria-estoque.php` | CRUD de categorias com `tipoCategoria` ENUM (perfil dinâmico), regras padrão de validade/controle e auditoria | `estoque.cadastros/categoria-estoque` |
| `pages/estoque/cadastros/locais-estoque.php` | CRUD de locais físicos de armazenagem com contagem de itens vinculados e proteção de FK | `estoque.cadastros/locais-estoque` |
| `pages/estoque/cadastros/itens-estoque.php` | CRUD contextual dinâmico (Medicamento/Alimento/Vestuário/Enfermagem), EAN USB, fator de conversão de embalagem e modal Ficha Completa | `estoque.cadastros/itens-estoque` |
| `pages/estoque/movimentacoes/entradas-estoque.php` | Entradas multi-itens transacionais, conversão automática, gestão de lotes, trava de colaborador responsável, estorno, `?comprovante=ID` e `?etiquetas=ID` (80×50 mm) | `estoque.movimentacoes/entradas-estoque` |
| `pages/estoque/movimentacoes/saidas-estoque.php` | Saídas multi-itens transacionais com baixa automática FEFO (ou lote específico), bloqueio de saldo negativo, estorno e `?comprovante=ID` | `estoque.movimentacoes/saidas-estoque` |
| `pages/estoque/movimentacoes/inventario-estoque.php` | Conferência física por recorte, divergência ao vivo, ajuste transacional de saldos/lotes, histórico e ata oficial (`?imprimir=ID` e `?pdf=ID`) | `estoque.movimentacoes/inventario-estoque` |
| `pages/estoque/movimentacoes/lista-reposicao.php` | Geração e persistência de listas de reposição, controle de status, comparativo *saldo no pedido × hoje*, WhatsApp e PDF (`?imprimir=ID`, `?pdf=ID`) | `estoque.movimentacoes/lista-reposicao` |
| `pages/estoque/relatorios/categoria-estoque.php` | Relatório configurável via `relatorio-engine.php` | `estoque.relatorios/categoria-estoque` |
| `pages/estoque/relatorios/locais-estoque.php` | Relatório configurável via `relatorio-engine.php` | `estoque.relatorios/locais-estoque` |
| `pages/estoque/relatorios/itens-estoque.php` | Relatório gerencial **Posição Atual de Estoque** (síntese por categoria, prioridades em embalagens, folha de prancheta e `?pdf=1` Dompdf) | `estoque.relatorios/itens-estoque` |
| `pages/estoque/relatorios/movimentacoes-estoque.php` | Relatório gerencial **Extrato de Movimentações / Kardex** com totalizadores por finalidade e `?pdf=1` Dompdf | `estoque.relatorios/movimentacoes-estoque` |
| `pages/estoque/relatorios/validades-lotes.php` | Relatório gerencial **Controle de Validades e Lotes (FEFO)** agrupado por urgência e `?pdf=1` Dompdf | `estoque.relatorios/validades-lotes` |

### Infraestrutura Compartilhada Criada/Evoluída com o Módulo

| Arquivo | Responsabilidade Técnica |
| --- | --- |
| `components/estoque/navbar-estoque.php` e `sidebar-estoque.php` | Delegam renderização para `components/module-navbar.php` e `components/module-sidebar.php` com chave `'estoque'` |
| `components/searchable-combobox.php` | Componente PHP reutilizável que renderiza comboboxes pesquisáveis padronizados no formato **`ID - Nome`** |
| `assets/js/searchable-combobox.js` | Motor JS com suporte a campos opcionais, evento `change`/`searchable-change`, `window.initSearchableCombobox`, `setSearchableValue` e flutuação `position: fixed` (`data-searchable-fixed="1"`) para tabelas e modais |
| `db/migrate.php` | Runner CLI de migrações incrementais (`--status`, `--baseline`, `--baseline=AAAAMMDD`) apoiado na tabela `tbSchemaMigration` |

---

# 2. Modelagem Relacional do Banco de Dados

O módulo acrescenta **10 tabelas** (mais a tabela utilitária `tbSchemaMigration` do runner), todas com nomenclatura exata em CamelCase (compatibilidade estrita com MySQL/MariaDB em servidores Linux com `lower_case_table_names = 0`), charset `utf8mb4_unicode_ci` e chaves estrangeiras em `tbUsuario` para auditoria.

## 2.1 Resumo das Tabelas

| Tabela | Chave Primária | Relacionamentos Principais | Papel na Arquitetura |
| --- | --- | --- | --- |
| `tbCategoriaEstoque` | `idCategoriaEstoque` | `tbUsuario` | Classificação livre + `tipoCategoria` ENUM para comportamento dinâmico do formulário |
| `tbLocalEstoque` | `idLocalEstoque` | `tbUsuario` | Ambientes físicos de armazenagem (`tipoLocal` ENUM) |
| `tbItemEstoque` | `idItemEstoque` | `tbCategoriaEstoque`, `tbLocalEstoque`, `tbUsuario` | Catálogo mestre: `codigoBarras UNIQUE`, `unidadeMedida`, `unidadeEmbalagem`, `fatorConversao`, `quantidadeAtual`, `quantidadeMinima` e colunas contextuais |
| `tbLoteEstoque` | `idLoteEstoque` | `tbItemEstoque`, `tbLocalEstoque`, `tbUsuario` | Controle de lotes e validades com índice composto `idx_tbLoteEstoque_fefo (idItemEstoque, quantidadeAtual, dataValidade)` |
| `tbMovimentacaoEstoque` | `idMovimentacaoEstoque` | `tbFornecedorPrestador`, `tbDoadorContribuinte`, `tbAcolhido`, `tbColaborador`, `tbLocalEstoque`, `tbUsuario` | Cabeçalho único para `Entrada`, `Saída` e `Ajuste`, com status `Concluída`/`Cancelada` e trilha de estorno |
| `tbMovimentacaoEstoqueItem` | `idMovimentacaoItem` | `tbMovimentacaoEstoque` (`CASCADE`), `tbItemEstoque`, `tbLoteEstoque` | Itens de cada movimentação: `unidadeInformada`, `fatorAplicado`, `quantidadeInformada`, `quantidadeBase`, `direcaoAjuste`, `saldoAnterior`, `saldoPosterior` |
| `tbInventarioEstoque` | `idInventarioEstoque` | `tbLocalEstoque`, `tbCategoriaEstoque`, `tbMovimentacaoEstoque`, `tbUsuario` | Cabeçalho de cada balanço físico com contagem de itens, divergências e referência ao ajuste gerado |
| `tbInventarioEstoqueItem` | `idInventarioItem` | `tbInventarioEstoque` (`CASCADE`), `tbItemEstoque` | Snapshot por item contado: `saldoSistema`, `saldoContado`, `diferenca` e `observacaoItem` |
| `tbListaReposicao` | `idListaReposicao` | `tbUsuario` | Cabeçalho das listas/pedidos de compra ou doação (`Aberta`, `Em andamento`, `Atendida`, `Cancelada`) |
| `tbListaReposicaoItem` | `idListaReposicaoItem` | `tbListaReposicao` (`CASCADE`), `tbItemEstoque` | Itens solicitados com snapshot de `saldoNoMomento`, `minimoNoMomento`, `quantidadeSolicitada`, `unidadeSolicitada` e `prioridade` |

## 2.2 Histórico de Migrations do Módulo

| Arquivo em `db/migrations/` | Alterações Aplicadas |
| --- | --- |
| `20261130_categoria_estoque.sql` | Criação inicial de `tbCategoriaEstoque` |
| `20261202_estoque_cadastros.sql` | Inclusão de `tipoCategoria` em `tbCategoriaEstoque` + criação de `tbLocalEstoque` e `tbItemEstoque` |
| `20261202_estoque_fator_conversao.sql` | Inclusão de `unidadeEmbalagem` e `fatorConversao` em `tbItemEstoque` |
| `20261202_estoque_movimentacoes.sql` | Criação de `tbLoteEstoque`, `tbMovimentacaoEstoque`, `tbMovimentacaoEstoqueItem`, `tbInventarioEstoque` e `tbInventarioEstoqueItem` |
| `20261202_estoque_lista_reposicao.sql` | Criação de `tbListaReposicao` e `tbListaReposicaoItem` |

---

# 3. Regras de Negócio e Algoritmos Críticos

## 3.1 Formulário Contextual Orientado a Perfil (`tipoCategoria`)

Para evitar hardcoding por nome de categoria (que o usuário cadastra livremente), `tbCategoriaEstoque.tipoCategoria` define o comportamento de interface e validação de `itens-estoque.php`:

- No front-end, o atributo `data-tipo-categoria` nas opções do combobox pesquisável alterna dinamicamente rótulos, placeholders e visibilidade dos blocos `#secaoMedicamento`, `#secaoConservacao` e `#secaoVestuario`.
- No back-end (`POST salvar`), o servidor consulta `tbCategoriaEstoque.tipoCategoria` e higieniza (zera para `NULL`/padrão) colunas contextuais incompatíveis com o perfil escolhido, garantindo integridade independentemente do cliente.

## 3.2 Conversão de Embalagens (Entrada × Consumo)

- O saldo persistido (`tbItemEstoque.quantidadeAtual` e `tbLoteEstoque.quantidadeAtual`) é **sempre armazenado na menor unidade de consumo (`unidadeMedida`)** em `DECIMAL(12,3)`.
- Nas entradas e saídas, o cliente envia apenas `modoUnidade` (`'embalagem'` ou `'base'`) e `quantidadeInformada`. O servidor **nunca confia no fator vindo do navegador**: lê `unidadeEmbalagem` e `fatorConversao` diretamente do banco sob `FOR UPDATE` e calcula `quantidadeBase = round($quantidadeInformada * $fatorAplicado, 3)`.
- Em `tbMovimentacaoEstoqueItem`, ficam gravados tanto os dados informados (`3 cx`, fator `20`) quanto o efeito real em estoque (`60 comp`), preservando transparência contábil e preparando integração direta com a dispensação de medicamentos no futuro **Módulo Atendimento**.

## 3.3 Motor Transacional e Baixa Automática FEFO

Todas as operações que alteram saldo (`entradas-estoque.php`, `saidas-estoque.php` e `inventario-estoque.php`) executam dentro de `beginTransaction()` com bloqueio pessimista (`SELECT ... FOR UPDATE`) nos registros afetados de `tbItemEstoque` e `tbLoteEstoque`:

1. **Validação de saldo:** toda saída valida `quantidadeBase <= quantidadeAtual + 0.0001`, impedindo saldo negativo mesmo sob concorrência.
2. **Ordenação FEFO:** quando nenhum lote específico é informado na saída, os lotes positivos do item são ordenados por `(dataValidade IS NULL) ASC, dataValidade ASC, idLoteEstoque ASC`. O algoritmo percorre os lotes consumindo `min($restante, $dispLote)` até zerar o pedido, gravando um registro em `tbMovimentacaoEstoqueItem` por lote consumido com `saldoAnterior` e `saldoPosterior` encadeados.
3. **Estorno seguro:**
   - Estornar uma **Entrada** exige saldo suficiente no item **e** nos lotes vinculados (bloqueia se o lote já foi consumido em saídas).
   - Estornar uma **Saída** devolve integralmente `quantidadeBase` ao item e aos lotes originais.
   - A movimentação permanece registrada com `statusMovimentacao = 'Cancelada'`, `motivoCancelamento`, `canceladoPor` e `canceladoEm`.

## 3.4 Trava de Responsável e Integração Cross-Module

- **Responsável pelo recebimento (`entradas-estoque.php`):** para usuários comuns, o servidor ignora `$_POST['idColaboradorResponsavel']` e força o vínculo de `tbColaborador` associado ao `idUsuario` da sessão. Apenas `appIsPrimaryAdmin($usuarioAtual)` ou perfis com `administradorGlobal = 1` podem selecionar outro colaborador.
- **Licenciamento Modular:** todas as integrações com tabelas externas são protegidas em tempo de execução:
  - Doadores e Fornecedores em `entradas-estoque.php` só são consultados quando `appModuleEnabled('financeiro')` é verdadeiro.
  - Acolhidos em `saidas-estoque.php` só são consultados quando `appModuleEnabled('gestao-acolhidos')` é verdadeiro.
  - O card de resumo de Estoque em `pages/geral/dashboard-geral.php` só executa suas consultas quando `appModuleEnabled('estoque')` é verdadeiro.

---

# 4. Impressão Fiel, Etiquetas Térmicas e PDFs

- **Fidelidade de Cores na Impressão do Navegador:** todos os documentos imprimíveis do módulo aplicam `* { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }` no `@media print`, assegurando cabeçalhos escuros (`#1e293b`), barras de progresso e badges coloridos mesmo com "Gráficos de segundo plano" desativado no navegador.
- **Etiquetas Térmicas (`entradas-estoque.php?etiquetas=ID`):** página dedicada com `@page { size: 80mm 50mm; margin: 2mm; }` e quebra automática (`page-break-after: always`) por item da entrada, exibindo instituição, nome, dosagem, lote, quantidade, validade em caixa destacada e local.
- **PDFs Oficiais (Dompdf `^3.1`):** relatórios gerenciais (`itens-estoque.php`, `movimentacoes-estoque.php`, `validades-lotes.php`), Atas de Balanço (`inventario-estoque.php?pdf=ID`) e Listas de Reposição (`lista-reposicao.php?pdf=ID`) renderizam com fonte `DejaVu Sans` (suporte total UTF-8/acentos) e cabeçalho institucional automático de `tbInformacoesInstituicao`.
