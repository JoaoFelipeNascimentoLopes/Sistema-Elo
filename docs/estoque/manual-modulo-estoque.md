---
title: Manual do Usuário — Módulo Estoque
subtitle: Guia Prático de Operação: Catálogo Contextual, Fator de Conversão de Embalagens, Entradas com Etiquetas Térmicas, Saídas FEFO, Inventário Físico, Lista de Reposição e Relatórios
module: Módulo Estoque · Manual do Usuário
system: Sistema Elo — Gerenciamento de Casas de Acolhimento
author: João Felipe
version: 1.0
date: 02/12/2026
toc_heading: Conteúdo do Manual
---

# 1. Visão Geral do Módulo Estoque

O **Módulo Estoque** centraliza o controle de todos os suprimentos, medicamentos, alimentos, itens de higiene, enxoval e materiais de enfermagem da casa de acolhimento. Ele foi projetado para a realidade de instituições beneficentes — que recebem tanto compras formais quanto doações avulsas — unindo praticidade no dia a dia, rastreabilidade por **lote e validade (FEFO)**, conversão automática entre **embalagem de entrada** (ex.: caixa com 20 comprimidos) e **unidade de consumo** (ex.: 1 comprimido), impressão de **etiquetas térmicas**, conferência periódica por **inventário físico** e geração de **listas de reposição** prontas para compra ou campanhas de doação via WhatsApp e PDF.

## 1.1 Organização do Menu

As telas do Módulo Estoque estão divididas em quatro grupos no menu lateral:

| Grupo | Telas Disponíveis | Finalidade Principal |
| --- | --- | --- |
| **Dashboards** | Dashboard de Estoque | Painel executivo com saúde do estoque (%), ruptura, alertas FEFO, gráfico 6 meses, listas abertas e últimas movimentações |
| **Cadastros** | Categorias de Estoque, Locais de Armazenagem, Itens e Suprimentos | Estruturar perfis dinâmicos de cadastro, ambientes físicos e catálogo de produtos com conversão de embalagens |
| **Movimentações** | Entradas de Materiais, Saídas e Requisições, Inventário / Balanço Físico, Lista de Reposição | Registrar recebimentos, baixas FEFO, balanços físicos com ajuste automático e pedidos salvos de compra/doação |
| **Relatórios** | Categorias de Estoque, Locais de Armazenagem, Posição Atual de Estoque, Extrato de Movimentações / Kardex, Controle de Validades e Lotes | Emitir relatórios executivos, folha de prancheta, kardex por item e controle de vencimentos em PDF |

## 1.2 Padrões de Uso e Segurança

- **Abas Pesquisa e Manutenção:** cadastros e movimentações mantêm a aba **Pesquisa** (com filtro instantâneo e paginação configurável) e a aba **Manutenção** para lançamentos.
- **Comboboxes Pesquisáveis (`ID - Nome`):** todos os campos que puxam dados de outra tabela (Categoria, Local, Item, Doador, Fornecedor, Acolhido e Colaborador) permitem pesquisar digitando o **ID** ou o **nome**.
- **Auditoria em Todas as Movimentações:** todos os formulários de movimentação exibem os campos somente leitura **Criado por** e **Alterado por**, além do registro automático no **Log de Auditoria Global**.
- **Estorno em vez de Exclusão:** entradas e saídas concluídas não são apagadas — podem ser **estornadas** com justificativa obrigatória, preservando a trilha de auditoria e revertendo os saldos com segurança.

---

# 2. Fluxo Recomendado de Operação

```text
[1. Estrutura Base]     Categorias de Estoque (Perfil) + Locais de Armazenagem
          │
          ▼
[2. Catálogo]           Itens e Suprimentos (EAN + Unidade de Consumo + Embalagem/Fator)
          │
          ▼
[3. Recebimento]        Entradas de Materiais (Compra/Doação + Lote/Validade + Etiquetas 80×50mm)
          │
          ▼
[4. Consumo Diário]     Saídas e Requisições (Baixa FEFO automática — vence primeiro)
          │
          ▼
[5. Controle & Compra]  Inventário / Balanço Físico (Ata PDF) + Lista de Reposição (WhatsApp / PDF)
```

---

# 3. Dashboard de Estoque

O **Dashboard de Estoque** oferece uma leitura instantânea da situação do almoxarifado e da farmácia:

- **Ações Rápidas no Topo:** botões diretos para **Nova Entrada**, **Nova Saída**, **Lista de Reposição** e **Posição PDF** (exibidos conforme as permissões do usuário).
- **5 Indicadores Executivos:**
  1. **Saúde do estoque (%):** percentual de itens ativos com saldo acima do mínimo.
  2. **Ruptura / Repor:** soma de itens zerados e abaixo do mínimo.
  3. **Validades (FEFO):** lotes já vencidos ou vencendo nos próximos 30 dias.
  4. **Movimentações (mês):** contagem de entradas, saídas e ajustes concluídos no mês atual.
  5. **Listas em aberto:** listas de reposição ainda com status *Aberta* ou *Em andamento*.
- **Gráfico de 6 Meses:** comparativo mensal entre Entradas e Saídas.
- **Alertas de Validade (FEFO):** mostra os lotes mais próximos do vencimento com local e saldo.
- **Prioridades de Reposição:** destaca itens críticos já sugerindo a quantidade em embalagens (ex.: `Repor: 2 cx`).
- **Saúde por Categoria, Listas Abertas e Último Balanço:** visão rápida das áreas que precisam de atenção.

> **Integração com o Dashboard Geral:** usuários com permissão de Estoque visualizam também o card resumido **Estoque e Suprimentos** diretamente no **Dashboard Geral**.

---

# 4. Cadastros do Módulo

## 4.1 Categorias de Estoque (Perfil Dinâmico)

Cada categoria possui um **nome livre** definido pela instituição (ex.: *Farmácia Básica*, *Analgésicos*, *Cesta Básica*, *Rouparia*) vinculado a um **Perfil / Tipo do formulário**:

| Perfil (`tipoCategoria`) | Comportamento no Cadastro de Itens |
| --- | --- |
| **Medicamento** | Adapta rótulos para *Nome do medicamento*, *Laboratório/Fabricante* e *Princípio ativo*, exibe o bloco **Dados Farmacêuticos** (dosagem, forma farmacêutica, via de administração e receita) + **Conservação** e pré-marca controle de validade |
| **Alimento** | Adapta rótulos para mantimentos/informações nutricionais, exibe **Conservação** (ambiente, refrigerado, congelado) e pré-marca controle de validade |
| **Vestuário / Enxoval** | Exibe o campo **Tamanho / Medida** (P, M, G, Solteiro, Casal etc.) |
| **Material de Enfermagem** | Adapta rótulos para especificações técnicas de enfermagem |
| **Higiene / Limpeza** e **Insumo Geral** | Mantém o formulário direto e objetivo |

Também é possível marcar se a categoria **controla validade/lote** ou é de **acesso restrito / controlado** por padrão.

## 4.2 Locais de Armazenagem

Permite organizar os ambientes físicos onde os materiais são guardados (*Despensa / Cozinha*, *Farmácia / Enfermaria*, *Almoxarifado Geral*, *Higiene / Limpeza*, *Rouparia / Enxoval*, *Geladeira / Câmara Fria* ou *Outro*). O sistema exibe a contagem de itens vinculados a cada local e impede exclusão caso haja itens ou lotes associados.

## 4.3 Itens e Suprimentos

Tela central do catálogo com **adaptação dinâmica pela categoria selecionada**:

- **Código de barras (EAN):** compatível com **leitor USB** — ao bipar o produto, o `Enter` enviado pelo leitor avança automaticamente para o campo de nome sem enviar o formulário antes da hora.
- **Unidade de Consumo vs. Conversão de Embalagem:**
  - **Unidade de consumo / controle:** sempre a menor unidade usada nas saídas e na futura medicação do Atendimento (ex.: `comp`, `un`, `frasco`, `kg`).
  - **Conversão de embalagem *(opcional)*:** permite informar a embalagem de compra/doação (ex.: `cx`) e a quantidade de consumo dentro dela (ex.: `20`). O sistema exibe a prévia ao vivo (`1 cx = 20 comp`).
  - **Visualização amigável do saldo:** na tabela e na **Ficha Completa**, um saldo de `59 comp` com fator `20` aparece automaticamente como **`59 comp`** e abaixo **`2 cx + 19 comp`**.
- **Estoque mínimo:** define o ponto de alerta para os indicadores de ruptura e para a **Lista de Reposição**.

---

# 5. Movimentações do Módulo

## 5.1 Entradas de Materiais

Registra o recebimento de mercadorias com suporte a **múltiplos itens em uma única entrada**:

1. Escolha o **Tipo de entrada** (`Doação`, `Compra`, `Devolução`, `Transferência` ou `Outro`), data/hora e documento/NF.
2. Em **Doação** ou **Compra**, é possível vincular um Doador ou Fornecedor já cadastrado no Módulo Financeiro (quando habilitado) ou preencher o campo livre de origem.
3. **Colaborador responsável pelo recebimento:** por segurança, o campo fica **travado com o colaborador vinculado ao usuário logado** — somente logins de **Administrador Global** podem alterá-lo para lançar em nome de outro colega.
4. **Lançamento de itens:** use o campo de **leitor de código de barras** ou o combobox pesquisável (`ID - Nome`). Se o item possuir fator de conversão, você pode lançar em embalagem fechada (ex.: `3 cx`) e o sistema calcula ao vivo **`= +60 comp`**.
5. **Lote e Validade:** itens com controle de validade exigem o preenchimento da data de validade (o nº do lote é preenchido automaticamente caso fique em branco).
6. **Documentos e Estorno:** na aba **Pesquisa**, cada entrada permite abrir **Detalhes**, imprimir o **Comprovante A4 de Recebimento**, imprimir **Etiquetas Térmicas 80 × 50 mm** (com nome, dosagem, lote, validade em destaque e local) ou **Estornar** a entrada (desde que o saldo/lote ainda não tenha sido consumido).

## 5.2 Saídas e Requisições de Materiais (FEFO)

Controla todas as retiradas e baixas do estoque (`Consumo Interno`, `Dispensação / Acolhido`, `Transferência`, `Perda / Avaria`, `Vencimento / Descarte`, `Outro`):

- **Vínculo com Acolhido:** ao escolher *Dispensação / Acolhido*, exibe o combobox pesquisável de acolhidos ativos.
- **Baixa automática FEFO (*First Expired, First Out*):** por padrão, o sistema baixa automaticamente dos lotes que **vencem primeiro**, dividindo entre dois lotes quando necessário. Caso precise descartar um lote específico (ex.: lote vencido), basta selecioná-lo manualmente na coluna de lote.
- **Bloqueio de saldo negativo:** o sistema nunca permite baixar uma quantidade maior que o saldo disponível.
- **Comprovante e Estorno:** cada saída gera um **Comprovante de Requisição / Entrega** imprimível e permite **Estorno** com devolução automática dos saldos aos itens e lotes originais.

## 5.3 Inventário / Balanço Físico

Permite auditar o estoque físico e corrigir divergências com rastreabilidade total:

1. Na aba **Manutenção**, filtre opcionalmente por **Local** e/ou **Categoria** (por exemplo, contar apenas a *Farmácia*).
2. Se desejar fazer a contagem na prancheta, clique em **Imprimir folha de conferência (prancheta)**.
3. Digite as quantidades encontradas fisicamente (use o botão **Copiar saldo do sistema p/ todos** para agilizar e alterar apenas os itens divergentes). O sistema calcula **OK**, **Sobra (+)** ou **Falta (-)** em tempo real.
4. Ao finalizar, o sistema gera automaticamente uma movimentação de **Ajuste (`Inventário / Balanço`)**, atualiza saldos/lotes e arquiva o balanço no histórico.
5. Na aba **Pesquisa**, você pode consultar detalhes, **Imprimir** ou **Baixar PDF oficial da Ata de Balanço Físico** (com cabeçalho institucional, **índice de acuracidade %**, sobras, faltas e assinaturas).

## 5.4 Lista de Reposição (Compras e Campanhas de Doação)

Mantém o histórico organizado de tudo o que foi solicitado para compra ou campanha de doação:

- **Aba Manutenção:** lista automaticamente itens zerados, abaixo do mínimo e com lotes vencendo em 30 dias, sugerindo a reposição já arredondada em **embalagens fechadas** (editável). Clique em **Salvar lista de reposição** para gravar o pedido no banco.
- **Aba Pesquisa (Histórico):** exibe todas as listas salvas por data, permite atualizar o **Status** (*Aberta*, *Em andamento*, *Atendida*, *Cancelada*), consultar o modal **Ver itens** comparando **Saldo no pedido × Saldo hoje**, **Copiar para WhatsApp** em 1 clique (formatado por prioridade) e gerar **Impressão / PDF oficial** do pedido salvo.

---

# 6. Relatórios Gerenciais e PDFs

| Relatório | Recursos Principais |
| --- | --- |
| **Categorias de Estoque** | Motor configurável (filtros, agrupamento, ordenação e PDF) |
| **Locais de Armazenagem** | Motor configurável com contagem de itens vinculados e PDF |
| **Posição Atual de Estoque** | Relatório executivo com cabeçalho institucional, 6 KPIs, síntese por categoria, quadro de prioridades de reposição em embalagens, agrupamento flexível, **modo folha de conferência física (prancheta)** e PDF (Paisagem/Retrato) |
| **Extrato de Movimentações / Kardex** | Filtros por período, item (gera **Kardex completo**), categoria, tipo, finalidade e colaborador; mostra saldo *Antes → Depois*, lote e PDF oficial |
| **Controle de Validades e Lotes (FEFO)** | Agrupamento automático por urgência (*Vencidos*, *Até 30 dias*, *31 a 60 dias*, *No prazo*), prazo restante em dias, equivalência em embalagens e PDF oficial |
