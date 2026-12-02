<p align="center">
  <img src="./assets/imgs/logo-elo.png" alt="Logo Sistema Elo" width="110">
</p>

<h1 align="center">Sistema Elo</h1>

<p align="center">
  <strong>Sistema Web de Gerenciamento para Casas de Acolhimento</strong>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.1+">
  <img src="https://img.shields.io/badge/MySQL%20%2F%20MariaDB-InnoDB-4479A1?style=flat-square&logo=mysql&logoColor=white" alt="MySQL / MariaDB">
  <img src="https://img.shields.io/badge/Tailwind_CSS-CDN-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white" alt="Tailwind CSS">
  <img src="https://img.shields.io/badge/Dompdf-3.1-E34F26?style=flat-square" alt="Dompdf 3.1">
</p>

---

## Sobre o Projeto

O **Sistema Elo** é uma aplicação web desenvolvida para centralizar e organizar a rotina administrativa, financeira, de estoque e assistencial de **casas de acolhimento**. A plataforma oferece controle de acesso granular por perfis, licenciamento modular por cliente, gestão de equipe e voluntários (com foto e emissão de crachás), mapa interativo de escala de plantões, agenda institucional integrada, controle de documentos e certidões com alertas de vencimento, livro de plantão com mural de avisos, trilha de auditoria centralizada com espelhamento em `.log`, gestão financeira completa (incluindo metas orçamentárias e recibos de doação), controle completo de estoque e farmácia (com perfis dinâmicos, fator de conversão de embalagens, lotes/validade FEFO, etiquetas térmicas, balanço físico e lista de reposição), acompanhamento de acolhidos, fichas médicas, ocupação de leitos e geração de relatórios personalizados em PDF.

---

## Tecnologias Utilizadas

- **Back-end:** PHP 8.1+ com PDO (`utf8mb4`, prepared statements e transações SQL)
- **Banco de Dados:** MySQL / MariaDB (`db_elo`, engine `InnoDB`)
- **Front-end:** HTML5, Tailwind CSS (CDN com tema personalizado), JavaScript Vanilla (ES6+), Google Fonts (*Poppins*) e Phosphor Icons
- **Geração de PDF:** [Dompdf](https://github.com/dompdf/dompdf) (`^3.1`) via Composer
- **Integrações Externas:** API [ViaCEP](https://viacep.com.br/) para preenchimento automático de endereços

---

## Funcionalidades Implementadas

### Segurança, Autenticação e Controle de Acesso (RBAC)

- **Autenticação segura:** login com validação via `password_hash`/`password_verify`, cookies `HttpOnly` + `SameSite=Lax` e proteção **CSRF** em todas as requisições POST.
- **Sessões isoladas por aba:** controle de sessão individual por aba (`tabToken` + `BroadcastChannel`), evitando conflitos entre abas simultâneas.
- **Gestão de sessão e senhas:**
  - Tempo de expiração de sessão configurável por usuário (30 a 180 minutos), com renovação controlada.
  - Política de senha forte (mínimo de 8 caracteres com letra maiúscula, minúscula, número e caractere especial).
  - Suporte a bloqueio de conta, ativação/inativação e troca obrigatória de senha no acesso.
- **Permissões granulares (RBAC):** controle de acesso por módulo e por tela armazenado em JSON (`tbPerfilAcesso`), com perfil protegido de **Administração Global**.
- **Navegação inteligente e responsiva (PC, tablet e celular):** barra superior unificada (`components/module-navbar.php`) e menu lateral dinâmico (`components/module-sidebar.php`) com busca em tempo real (sem distinção de acentos), destaque da tela ativa e modo **gaveta lateral retrátil (*drawer*)** para tablets e smartphones, além de folha de responsividade global (`assets/css/responsive.css`) com suporte a `100dvh`, rolagem suave em tabelas, modais adaptáveis e redirecionamento automático na raiz (`index.php`).
- **Pesquisa e paginação global:** todas as abas de pesquisa dos CRUDs contam com filtro instantâneo e barra de paginação configurável (`10`, `25`, `50` ou `100` registros por página), além de comboboxes com autocomplete AJAX nas seleções de alto volume.
- **Auditoria global automática:** além dos carimbos de criação e alteração em cada cadastro/movimentação, o sistema possui um motor de **auditoria centralizada** (`tbLogAuditoria` + espelhamento em `.log`) que captura automaticamente eventos de segurança, criações, edições, exclusões e exportações em PDF de **todos os módulos atuais e futuros**.
- **Configurações Pessoais, Instituição e Tema (Engrenagem):** menu global presente em todas as barras superiores com **Alterar Senha**, **Informações da Instituição** (CNPJ, razão social, nome fantasia, contato e endereço via ViaCEP, usados em crachás e recibos) e **Aparência e Tema** (**Tema Claro** e **Tema Escuro** salvos individualmente por login, sem flash na navegação e com proteção automática para impressão e crachás).

---

### Módulo Geral

- **Dashboard**
  - **Dashboard Geral:** visão executiva integrada com layout dinâmico em duas colunas, indicadores de acolhidos ativos, ocupação de leitos, equipe/voluntários, pendências do plantão, usuários e alertas de segurança, **Plantonistas de Hoje**, **Próximos Eventos da Agenda** (com destaque automático *"Você está envolvido"* para o usuário logado vinculado a colaborador), alertas de **Documentos e Certidões** (vencidos / vencendo em breve), mural de avisos fixados, atividade recente de auditoria posicionada dinamicamente logo abaixo do mural, resumo financeiro do mês, card de saúde e alertas de **Estoque e Suprimentos** (respeitando licenciamento modular e permissões) e atalhos rápidos.
- **Cadastros**
  - **Usuários:** inclusão, edição, ativação/inativação, bloqueio de acesso, definição de perfil, troca forçada de senha e tempo de expiração da sessão.
  - **Perfis de Acesso:** gerenciamento completo de perfis com matriz de permissões por módulo, categoria e tela (com seleção em lote por módulo).
  - **Colaboradores e Voluntários:** cadastro da equipe da instituição (colaboradores, voluntários, estagiários e terceirizados) com validação de CPF, upload de foto ou captura por webcam em diretório privado (`uploads/colaboradores/`), cargo/função, registro profissional, turno, endereço via ViaCEP, vínculo opcional com usuário do sistema e **Emissão de Crachá de Identificação Funcional** em modal na mesma aba — padrão CR80 (`54 × 86 mm`) com modos para **Impressora Caseira A4 (frente/verso dobrável)**, **Papel Adesivo (2× frente)** e **PDF para Gráfica (CR80 + 3 mm de sangria e marcas de corte via Dompdf)**.
  - **Documentos e Certidões Institucionais:** controle de documentos obrigatórios (alvarás, AVCB, CMAS/CMDCA, CNDs, estatuto, atas e convênios) com anexo privado (PDF/imagem até 10 MB), visualizador em modal na mesma aba, opção de documento permanente, prazo configurável de alerta, status automático (**Válido**, **Vencendo em breve**, **Vencido**, **Desatualizado**), fluxo guiado **Renovar** (marca automaticamente a versão anterior como *Desatualizado* ao subir a nova via) e alternância rápida em 1 clique para remover documentos antigos dos alertas.
- **Movimentações**
  - **Escala de Plantões:** mapa visual interativo (visão **Semanal Turnos × Dias** e **Mensal**) com dock lateral da equipe ativa, **arrastar e soltar (drag-and-drop)** para alocar ou mover plantões, edição de status/horários/observações, detecção de turnos descobertos e conflitos no mesmo dia, cópia da semana anterior em 1 clique e impressão em A4 paisagem para mural.
  - **Agenda Institucional:** calendário mensal interativo com clique/duplo-clique no dia, **drag-and-drop** para reagendar eventos, pauta lateral do dia, seletor visual com fotos para vincular múltiplos participantes (colaboradores, voluntários, estagiários e terceirizados), filtros por categoria/"Meus eventos", impressão A4 paisagem e exibição personalizada no Dashboard Geral.
  - **Livro de Plantão e Avisos:** registro de passagens de turno, ocorrências e avisos gerais com mural de avisos fixados no topo, prioridade, acompanhamento de status/resolução, vínculo opcional com colaborador e acolhido via autocomplete, filtros e impressão/PDF da folha de plantão.
  - **Log de Auditoria (Global):** trilha centralizada com captura automática de **todos os módulos existentes e futuros**, filtro dinâmico de módulos, cards de resumo, filtros combinados (incluindo combobox de usuário com autocomplete AJAX), paginação configurável (`10 / 25 / 50 / 100`), modal de detalhes técnicos, impressão/PDF, **gravação automática em arquivos `.log` no servidor (`logs/auditoria-AAAA-MM.log`)**, **exportação `.log`**, **política configurável de retenção automática** (*Nunca apagar*, `30/60/90/180/365` dias ou prazo personalizado), limpeza manual imediata e **exclusão seletiva com checkboxes**.
- **Relatórios**
  - **Usuários por Perfis:** consulta filtrada e exportação em PDF.
  - **Matriz de Permissões por Perfil:** relatório em modo comparativo (Telas × Perfis) ou detalhado por perfil, com filtros por perfil, módulo e categoria, prévia de impressão e exportação em PDF via Dompdf.
  - **Colaboradores e Voluntários:** relatório configurável com filtros dinâmicos, agrupamentos, ordenação, prévia de impressão e exportação em PDF via Dompdf.

---

### Módulo Financeiro

- **Dashboard Financeiro**
  - Seletor de **mês e ano de competência** (`<` / `>` / seletor mensal / botão *Mês atual*) para consultar tanto o mês vigente quanto fechamentos anteriores.
  - Indicadores da competência: saldo líquido acumulado (total ou acumulado até a competência consultada), entradas efetivadas, saídas efetivadas, saldo mensal e resumo de pendências, com modo de privacidade (*Ocultar valores*).
  - Comparativo histórico de 6 meses (entradas × saídas efetivadas).
  - Gráfico de distribuição de saídas por categoria na competência selecionada.
  - Barra de acompanhamento da **meta orçamentária mensal**.
  - Listagem rápida dos lançamentos mais recentes.
- **Cadastros**
  - **Categorias de Lançamentos:** classificação por natureza (`Entrada` ou `Saída`), descrição e status.
  - **Fontes de Recursos:** controle das origens dos recursos financeiros.
  - **Formas de Pagamento:** cadastro dos meios de pagamento e recebimento.
  - **Fornecedores/Prestadores:** cadastro para Pessoa Física ou Jurídica com CPF/CNPJ único, dados de contato e observações.
  - **Doadores/Contribuintes:** cadastro para Pessoa Física ou Jurídica com CPF/CNPJ único e endereço assistido via ViaCEP.
- **Movimentações**
  - **Lançamentos Financeiros:** controle de receitas e despesas com status (`Pendente` ou `Efetivado`), **baixa rápida em 1 clique (*Efetivar*)** direto na listagem, **anexo privado de comprovante/nota fiscal** (PDF, JPG, PNG ou WebP até 10 MB em `uploads/comprovantes-financeiros/` com visualizador em modal na mesma aba) e seleção via comboboxes pesquisáveis AJAX para categoria, fonte de recurso, forma de pagamento, fornecedor ou doador.
  - **Recibo de Doação (PDF):** emissão de comprovante numerado (`REC-AAAA-NNNNNN`) via Dompdf para doações efetivadas com doador identificado, preenchido com os dados da instituição e do doador.
  - **Metas Orçamentárias:** definição de valor orçado por competência (ano/mês) com detalhamento de despesas efetivadas e pendentes.
- **Relatórios (com filtros, agrupamentos e exportação em PDF)**
  - Categorias de Lançamentos
  - Fontes de Recursos
  - Formas de Pagamento
  - Fornecedores/Prestadores
  - Doadores/Contribuintes
  - Extrato de Lançamentos Financeiros
  - Resumo de Metas Orçamentárias

---

### Módulo Gestão de Acolhidos

- **Dashboard**
  - **Dashboard Gestão de Acolhidos:** indicadores em tempo real (acolhidos ativos, tempo médio de permanência, taxa de ocupação de leitos, acolhidos aguardando leito e movimento do mês), gráfico comparativo de **6 meses (admissões × desligamentos)**, **ocupação por bloco**, **acolhimentos recentes**, **Portaria em tempo real** (acolhidos fora da casa com destaque para atrasos/evasões e visitas em andamento), **aguardando leito**, **alertas clínicos** (alergias, dependências, relevâncias e pendências de ficha médica), **aniversariantes do mês** (*Hoje!*) e cobertura documental.
- **Cadastros**
  - **Acolhidos, Fichas Médicas e Documentos Pessoais:**
    - Cadastro completo com dados pessoais, validação de CPF, filiação (incluindo marcação de mãe/pai desconhecidos), situação de moradia/rua e endereço assistido via ViaCEP.
    - Foto do acolhido por **upload validado ou captura por webcam** (JPEG, PNG ou WebP até 5 MB), armazenada em diretório privado (`uploads/acolhidos/`) e entregue apenas para sessões autenticadas.
    - Histórico de **Fichas Médicas** integrado (tipo sanguíneo, alergias, dependências e relevâncias clínicas em tags).
    - Repositório de **Documentos Pessoais** anexados em storage privado (`uploads/documentos-acolhidos/`, PDF ou imagem até 10 MB) com visualizador em modal na mesma aba.
    - **Linha do Tempo do Acolhido:** modal cronológico interativo com todas as estadias, tempo de permanência, histórico de leitos ocupados e acesso direto aos termos de entrada e saída.
    - **Prontuário Consolidado (PDF):** documento unificado via Dompdf com foto 3:4 recortada proporcionalmente via GD, dados cadastrais, ficha médica, histórico de acolhimentos/acomodações e relação de documentos anexados.
  - **Blocos:** organização estrutural dos blocos da casa de acolhimento.
  - **Quartos:** gerenciamento de quartos vinculados aos blocos.
  - **Leitos:** controle individual de leitos vinculados aos quartos com status (`Ativo`, `Manutenção` ou `Inativo`).
- **Movimentações**
  - **Acolhimentos e Termos em PDF:** registro de admissões e desligamentos (datas, motivos, processo e responsável judicial, inventário de pertences na entrada), fluxo dedicado **Dar saída** com **importação em 1 clique dos itens da entrada** e conferência do **inventário de saída** (com baixa automática do leito), além da emissão em modal dos **Termos de Entrada e de Desligamento (PDF)**.
  - **Acomodações dos Acolhidos (Mapa Visual Interativo):** planta de blocos, quartos e leitos com fila de acolhidos ativos sem leito, fotos nos cards, **arrastar e soltar (drag-and-drop)** transacional (`FOR UPDATE`) para alocação e transferência, filtros de status, botão de atualização rápida e preservação do histórico com *snapshot* de bloco, quarto e leito.
  - **Controle de Visitas e Etiqueta Térmica de Visitante:** registro de entrada e saída de visitantes (com encerramento em 1 clique), gerenciamento de **visitantes autorizados e restrições/proibições judiciais** com alerta visual em tempo real e bloqueio preventivo no servidor, além da **geração automática de etiqueta adesiva para impressora térmica** (`VISITANTE`, nome, acolhido, vínculo, data/hora e 4 tamanhos configuráveis em mm + PDF).
  - **Saídas Temporárias (Portaria) e Etiqueta de Identificação:** controle de saídas externas (escola, trabalho, consulta, audiência, passeio, evasão etc.) com destino, acompanhante, previsão de retorno, alerta automático de **Atrasado** / **Evasão**, baixa de retorno em 1 clique e **geração automática de etiqueta térmica de identificação/emergência** (telefone e endereço da instituição em destaque para contato em caso de perda ou desorientação).
- **Relatórios (motor configurável com exportação em PDF)**
  - Suporte a filtros dinâmicos (texto, opções e intervalo de datas), seleção de atributos/colunas, agrupamento com totalizador, ordenação, estilização em zebra e configuração de papel, orientação e margens:
  - Acolhidos
  - Fichas Médicas
  - Acolhimentos
  - Blocos
  - Quartos
  - Leitos
  - Acomodações dos Acolhidos
  - Controle de Visitas
  - Saídas Temporárias

---

### Módulo Estoque

- **Dashboard**
  - **Dashboard de Estoque:** painel executivo com 5 KPIs (**saúde do estoque %**, ruptura/repor, alertas de validade FEFO, movimentações no mês e listas de reposição em aberto), gráfico comparativo de **6 meses (entradas × saídas)**, fila de **alertas de validade FEFO**, prioridades de reposição já sugeridas em embalagens, saúde por categoria, listas abertas, resumo do último balanço físico e feed das últimas movimentações.
- **Cadastros**
  - **Categorias de Estoque (Perfil Dinâmico):** nome livre definido pela instituição vinculado a um perfil de comportamento (`Insumo Geral`, `Medicamento`, `Alimento`, `Higiene / Limpeza`, `Vestuário / Enxoval` ou `Material de Enfermagem`) com regras padrão de validade e acesso restrito.
  - **Locais de Armazenagem:** organização dos ambientes físicos (*Farmácia / Enfermaria*, *Despensa / Cozinha*, *Almoxarifado Geral*, *Geladeira / Câmara Fria*, *Rouparia*, etc.) com contagem de itens vinculados.
  - **Itens e Suprimentos:** formulário contextual dinâmico que adapta rótulos e blocos conforme o perfil da categoria (ex.: **Dados Farmacêuticos** para Medicamentos, **Conservação** para Alimentos/Medicamentos, **Tamanho/Medida** para Vestuário), suporte a **leitor de código de barras USB (EAN)**, **conversão de embalagem de entrada × unidade de consumo** (ex.: `1 cx = 20 comp` com exibição amigável `59 comp` / `2 cx + 19 comp`) e modal **Ficha Completa**.
- **Movimentações**
  - **Entradas de Materiais:** lançamento multi-itens transacional (`Doação`, `Compra`, `Devolução`, `Transferência`, `Outro`) com leitor EAN, conversão automática de embalagens, controle de lotes e validades, vínculo opcional com Doadores/Fornecedores do Financeiro, trava de segurança no responsável pelo recebimento (editável apenas por Administrador Global), estorno seguro, **Comprovante A4 de Recebimento** e **Etiquetas Térmicas 80 × 50 mm de Lote e Validade**.
  - **Saídas e Requisições de Materiais:** baixa multi-itens transacional (`Consumo Interno`, `Dispensação / Acolhido`, `Transferência`, `Perda / Avaria`, `Vencimento / Descarte`, `Outro`) com **baixa automática FEFO** (*First Expired, First Out*) ou escolha manual de lote, bloqueio contra saldo negativo, **Comprovante de Requisição** e estorno com devolução aos lotes.
  - **Inventário / Balanço Físico:** conferência física por recorte (Local/Categoria), folha de prancheta, cálculo de divergência ao vivo (*OK*, *Sobra* ou *Falta*), ajuste transacional automático de saldos/lotes e **Ata Oficial de Balanço Físico em PDF (Dompdf)** com índice de **acuracidade do inventário (%)**.
  - **Lista de Reposição:** sugestão inteligente em embalagens fechadas para itens zerados, abaixo do mínimo ou vencendo em 30 dias, com **histórico salvo em banco**, controle de status (*Aberta*, *Em andamento*, *Atendida*, *Cancelada*), comparativo *saldo no pedido × saldo hoje*, **cópia formatada para WhatsApp** em 1 clique e **PDF oficial**.
- **Relatórios**
  - Categorias de Estoque (configurável em PDF)
  - Locais de Armazenagem (configurável em PDF)
  - **Posição Atual de Estoque:** relatório executivo com cabeçalho institucional, KPIs, síntese por categoria, prioridades de reposição em embalagens, agrupamento flexível, **modo folha de conferência física (prancheta)** e PDF (Dompdf)
  - **Extrato de Movimentações / Kardex:** rastreabilidade cronológica por período, item (`Kardex`), categoria, tipo, finalidade e colaborador com *Saldo Antes → Depois* e PDF (Dompdf)
  - **Controle de Validades e Lotes (FEFO):** agrupamento automático por urgência (*Vencidos*, *Até 30 dias*, *31 a 60 dias*, *No prazo*) e PDF (Dompdf)

---

### Módulos Previstos / Em Estruturação

- **Atendimento** (`pages/atendimento/`): estrutura de navegação, permissões e dashboard inicial prontos para desenvolvimento.

---

## Documentação dos Módulos

A pasta `docs/` organiza os manuais de uso e materiais de apoio por módulo do sistema, contando com um gerador padronizado de PDFs via Dompdf (`docs/gerar-pdf.php`):

- **Geral:**
  - **Manual do Usuário:** [Markdown](./docs/geral/manual-modulo-geral.md) · [PDF](./docs/geral/manual-modulo-geral.pdf) — guia prático de operação do Dashboard Geral, configurações (senha, instituição e tema claro/escuro), cadastros (usuários, perfis, colaboradores/crachá CR80 e documentos/renovação), escala de plantões, agenda, livro de plantão, log de auditoria e relatórios.
  - **Documentação Técnica (Desenvolvedor):** [Markdown](./docs/geral/documentacao-tecnica-geral.md) · [PDF](./docs/geral/documentacao-tecnica-geral.pdf) — arquitetura, modelagem das 11 tabelas, sessão isolada (`tabToken`), RBAC, tema escuro por login, motor de auditoria global automática, armazenamento privado, crachá CR80 (GD + Dompdf) e endpoints AJAX.
- **Financeiro:**
  - **Manual do Usuário:** [Markdown](./docs/financeiro/manual-modulo-financeiro.md) · [PDF](./docs/financeiro/manual-modulo-financeiro.pdf) — guia operacional completo com capa, sumário, passo a passo de cada tela, campos, validações e perguntas frequentes.
  - **Documentação Técnica (Desenvolvedor):** [Markdown](./docs/financeiro/documentacao-tecnica-financeiro.md) · [PDF](./docs/financeiro/documentacao-tecnica-financeiro.pdf) — arquitetura, modelagem de banco, CRUDs, closures PHP, endpoints AJAX, fluxos JS e guia de manutenção.
- **Gestão de Acolhidos:**
  - **Manual do Usuário:** [Markdown](./docs/gestao-acolhidos/manual-modulo-gestao-acolhidos.md) · [PDF](./docs/gestao-acolhidos/manual-modulo-gestao-acolhidos.pdf) — guia prático de operação do Dashboard, cadastro de acolhidos (webcam, ficha médica, documentos pessoais, linha do tempo e prontuário PDF), estrutura física, acolhimentos com inventário/termos, mapa drag-and-drop de leitos, controle de visitas, saídas temporárias, etiquetas térmicas e relatórios.
  - **Documentação Técnica (Desenvolvedor):** [Markdown](./docs/gestao-acolhidos/documentacao-tecnica-gestao-acolhidos.md) · [PDF](./docs/gestao-acolhidos/documentacao-tecnica-gestao-acolhidos.pdf) — arquitetura, modelagem das 11 tabelas, storage privado, prontuário GD+Dompdf, mapa transacional `FOR UPDATE`, portaria com restrições judiciais e motor de etiquetas térmicas.
- **Estoque:**
  - **Manual do Usuário:** [Markdown](./docs/estoque/manual-modulo-estoque.md) · [PDF](./docs/estoque/manual-modulo-estoque.pdf) — guia prático do Dashboard de Estoque, cadastros dinâmicos (perfis de categoria, locais e itens com fator de conversão de embalagem), entradas com etiquetas térmicas, saídas FEFO, inventário/ata PDF, lista de reposição salva (WhatsApp/PDF) e relatórios gerenciais.
  - **Documentação Técnica (Desenvolvedor):** [Markdown](./docs/estoque/documentacao-tecnica-estoque.md) · [PDF](./docs/estoque/documentacao-tecnica-estoque.pdf) — arquitetura, modelagem das 10 tabelas, migrations incrementais (`db/migrate.php`), componente global de combobox pesquisável (`ID - Nome`), motor transacional `FOR UPDATE` + FEFO, etiquetas térmicas e PDFs Dompdf.
- **Arquitetura Modular e Licenciamento:**
  - **Guia de Criação e Gestão de Módulos:** [Markdown](./docs/guia-criacao-e-gestao-de-modulos.md) · [PDF](./docs/guia-criacao-e-gestao-de-modulos.pdf) — habilitação/desabilitação de módulos por cliente (`config/modulos.php`) e passo a passo para criar novos módulos.
- Subpasta preparada para o próximo módulo: `docs/atendimento/`.

---

## Estrutura do Projeto

```text
Sistema_Elo/
├── assets/
│   ├── css/                  # Folhas de estilo específicas, responsividade global (responsive.css) e Tema Escuro global (theme-dark.css)
│   ├── imgs/                 # Logotipo e imagens estáticas
│   └── js/                   # Scripts de interface, sessões por aba, drawer móvel, paginação global, tema, combobox e Tailwind config
├── auth/                     # Login, logout, troca de senha, tema por login, RBAC, auditoria global (.log/retenção) e entrega segura de fotos e documentos
├── components/               # Navbar e sidebar unificados responsivos, combobox pesquisável (ID - Nome), toasts, modais e motor de relatórios
├── config/                   # Configuração opcional de módulos habilitados por cliente (modulos.example.php)
├── db/
│   ├── migrations/           # Scripts SQL incrementais de evolução do banco
│   ├── conexao.php           # Configuração da conexão PDO com MySQL/MariaDB
│   ├── migrate.php           # Runner CLI de migrations incrementais (tbSchemaMigration)
│   ├── schema.sql            # Estrutura completa das tabelas do sistema
│   └── setup.php             # Script CLI para criar tabelas e o Administrador Global
├── docs/
│   ├── atendimento/          # Documentação do módulo Atendimento
│   ├── estoque/              # Manual do Usuário e Documentação Técnica do Módulo Estoque (MD e PDF)
│   ├── financeiro/           # Manual do Usuário e Documentação Técnica do Financeiro (MD e PDF)
│   ├── geral/                # Manual do Usuário e Documentação Técnica do Módulo Geral (MD e PDF)
│   ├── gestao-acolhidos/     # Manual do Usuário e Documentação Técnica de Gestão de Acolhidos (MD e PDF)
│   └── gerar-pdf.php         # Script CLI para converter documentos Markdown em PDF via Dompdf
├── logs/                     # Arquivos mensais .log de auditoria no servidor (ignorado no Git)
├── pages/
│   ├── atendimento/          # Módulo de Atendimento (em estruturação)
│   ├── estoque/              # Dashboard, cadastros contextuais, entradas/etiquetas, saídas FEFO, inventário, lista de reposição e relatórios gerenciais
│   ├── financeiro/           # Dashboard, cadastros, movimentações, recibos e relatórios financeiros
│   ├── geral/                # Dashboard, usuários, perfis, colaboradores/crachá, documentos, escala, agenda, livro de plantão, log de auditoria e relatórios
│   ├── gestao-acolhidos/     # Dashboard, acolhidos/prontuário/documentos, estrutura física, acolhimentos/termos, mapa de leitos, visitas/saídas temporárias, etiquetas térmicas e relatórios
│   └── informacoes-instituicao.php
├── uploads/                  # Armazenamento privado local de fotos e documentos institucionais (ignorado no Git)
├── composer.json             # Dependências PHP (dompdf/dompdf)
├── index.php                 # Ponto de entrada na raiz (redirecionamento automático para login ou tela inicial)
└── Readme.md
```
