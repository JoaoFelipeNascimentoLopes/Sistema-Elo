---
title: Documentação Técnica — Módulo Gestão de Acolhidos
subtitle: Arquitetura, Modelagem das 11 Tabelas, Storage Privado, Prontuário e Termos PDF, Mapa Drag-and-Drop Transacional, Portaria e Etiquetas Térmicas
module: Módulo Gestão de Acolhidos · Guia do Desenvolvedor
system: Sistema Elo — Gerenciamento de Casas de Acolhimento
author: João Felipe
version: 1.0
date: 28/11/2026
toc_heading: Conteúdo da Documentação Técnica
---

# 1. Arquitetura Geral do Módulo Gestão de Acolhidos

Esta documentação detalha **100% da implementação técnica do Módulo Gestão de Acolhidos** do **Sistema Elo**: inventário de arquivos, chaves de permissão RBAC, modelagem relacional das **11 tabelas** (`InnoDB`, `utf8mb4_unicode_ci`), endpoints privados de fotos e documentos pessoais, motor de geração de PDFs especializados (Prontuário Consolidado com recorte GD 3:4, Termos de Entrada/Desligamento e Relatórios Configuráveis via `relatorio-engine.php`), alocação transacional de leitos (`FOR UPDATE`) com drag-and-drop AJAX, fluxo de portaria (visitas com motor de restrições judiciais e saídas temporárias) e gerador de etiquetas térmicas em dimensões milimétricas (`@page` + Dompdf).

A stack segue o padrão monolítico server-rendered do sistema: **PHP 8.1+ com PDO**, **MySQL/MariaDB**, **Tailwind CSS (CDN + `tailwind-config.js`)**, **Phosphor Icons**, **JavaScript Vanilla (ES6+)**, extensão **GD** (recorte proporcional de fotos) e **Dompdf (`^3.1`)**.

## 1.1 Mapa Completo de Arquivos do Módulo

| Caminho do Arquivo | Camada e Responsabilidade | Chave RBAC (`appRequirePage`) | Menu |
| --- | --- | --- | --- |
| `pages/gestao-acolhidos/dashboard-gestao-acolhidos.php` | Painel gerencial com KPIs, gráfico 6m, ocupação por bloco, portaria em tempo real, alertas clínicos e aniversariantes | `gestao-acolhidos.dashboard-gestao-acolhidos` | Visível |
| `pages/gestao-acolhidos/cadastros/acolhidos.php` | CRUD de acolhidos (webcam/upload + ViaCEP), Fichas Médicas, Documentos Pessoais e AJAX da Linha do Tempo | `gestao-acolhidos.cadastros/acolhidos` | Visível |
| `pages/gestao-acolhidos/cadastros/prontuario-acolhido.php` | PDF consolidado do acolhido (Dompdf + crop GD 3:4, stream inline ou `?download=1`) | `gestao-acolhidos.cadastros/acolhidos` | Oculta |
| `pages/gestao-acolhidos/cadastros/blocos.php` | CRUD de blocos estruturais | `gestao-acolhidos.cadastros/blocos` | Visível |
| `pages/gestao-acolhidos/cadastros/quartos.php` | CRUD de quartos vinculados a blocos | `gestao-acolhidos.cadastros/quartos` | Visível |
| `pages/gestao-acolhidos/cadastros/leitos.php` | CRUD de leitos vinculados a quartos (`Ativo`, `Manutenção`, `Inativo`) | `gestao-acolhidos.cadastros/leitos` | Visível |
| `pages/gestao-acolhidos/movimentacoes/acolhimento.php` | Admissões, inventário de entrada, fluxo *Dar saída* (`?editar=X&saida=1#secao-saida`), inventário de saída e baixa automática de leito | `gestao-acolhidos.movimentacoes/acolhimento` | Visível |
| `pages/gestao-acolhidos/movimentacoes/termo-acolhimento.php` | Emissão em PDF do Termo de Entrada (`tipo=entrada`) e Termo de Desligamento (`tipo=desligamento`) | `gestao-acolhidos.movimentacoes/acolhimento` | Oculta |
| `pages/gestao-acolhidos/movimentacoes/acomodacoes-acolhidos.php` | Mapa visual interativo de leitos com drag-and-drop AJAX (`acao=moverMapa`), dock de sem leito, filtros e histórico | `gestao-acolhidos.movimentacoes/acomodacoes-acolhidos` | Visível |
| `pages/gestao-acolhidos/movimentacoes/controle-visitas.php` | CRUD de visitas, CRUD de autorizações/restrições judiciais, validação AJAX/server-side e modal de etiqueta térmica | `gestao-acolhidos.movimentacoes/controle-visitas` | Visível |
| `pages/gestao-acolhidos/movimentacoes/saidas-temporarias.php` | Controle de portaria/saídas temporárias, detecção de atraso/evasão, baixa em 1 clique e modal de etiqueta de emergência | `gestao-acolhidos.movimentacoes/saidas-temporarias` | Visível |
| `pages/gestao-acolhidos/movimentacoes/etiqueta-portaria.php` | Gerador de etiquetas térmicas HTML/CSS (`@page Wmm Hmm`) e PDF Dompdf em 4 tamanhos (`80x50`, `100x60`, `58x40`, `80x80`) | Herda da tela de origem (`controle-visitas` ou `saidas-temporarias`) | Oculta |
| `pages/gestao-acolhidos/relatorios/*.php` | 9 relatórios configuráveis (`acolhidos`, `fichas-medicas` [oculta], `acolhimentos`, `blocos`, `quartos`, `leitos`, `acomodacoes`, `controle-visitas`, `saidas-temporarias`) | `gestao-acolhidos.relatorios/<slug>` | 8 Visíveis + 1 Oculta |

### Infraestrutura Auxiliar (`auth/` e `components/gestao-acolhidos/`)

| Arquivo | Responsabilidade Técnica |
| --- | --- |
| `auth/acolhido-fotos.php` e `auth/acolhido-foto.php` | Validação MIME real (`finfo`, JPEG/PNG/WebP até 5 MB), gravação em `uploads/acolhidos/` e entrega autenticada |
| `auth/acolhido-documentos.php` e `auth/acolhido-documento.php` | Validação MIME real (PDF/JPEG/PNG/WebP até 10 MB), gravação em `uploads/documentos-acolhidos/` e streaming autenticado (`inline` ou `download=1`) |
| `components/gestao-acolhidos/navbar-gestaoacolhidos.php` | Barra superior do módulo com modal de módulos e inclusão de `components/personal-settings-modal.php` (Tema Claro/Escuro, Senha, Instituição) |
| `components/gestao-acolhidos/sidebar-gestaoacolhidos.php` | Delega renderização do menu dinâmico para `components/module-sidebar.php` com `$sidebarModuleKey = 'gestao-acolhidos'` |
| `components/gestao-acolhidos/relatorio-engine.php` | Motor declarativo de relatórios configuráveis (filtros, colunas, agrupamentos, ordenação, zebra, papel/margens e renderização Dompdf) |

---

# 2. Modelagem de Banco de Dados (11 Tabelas)

As tabelas do módulo residem em `db/schema.sql`, com evoluções incrementais versionadas em `db/migrations/` (incluindo `20261128_documentos_acolhido.sql`, `20261128_inventario_saida.sql` e `20261128_visitas_saidas_temporarias.sql`).

## 2.1 Diagrama de Relacionamentos (ER)

```text
  tbBloco (idBloco) ──1:N──► tbQuarto (idQuarto) ──1:N──► tbLeito (idLeito, statusLeito)
                                                                 │ 1:N (fimEm IS NULL = ocupado)
                                                                 ▼
  tbAcolhido (idAcolhido) ──1:N──► tbAcolhimento (idAcolhimento) ──1:N──► tbAcomodacaoAcolhido
       │                                │       (inventarioPertences,        (bloco/quarto/leitoSnapshot)
       │                                │        inventarioSaida)
       ├──1:N──► tbFichaMedica          ├──1:N──► tbVisitaAcolhido (situacaoVisita, entrada/saida)
       ├──1:N──► tbDocumentoAcolhido    └──1:N──► tbSaidaTemporaria (motivo, destino, previsaoRetorno, status)
       └──1:N──► tbVisitanteAutorizacao (tipoPermissao ENUM('Autorizado','Restrito / Proibido'))
```

## 2.2 Catálogo Técnico das Tabelas

| Tabela | Chave Primária | Campos-Chave e Restrições | Finalidade |
| --- | --- | --- | --- |
| `tbAcolhido` | `idAcolhido` | `cpf` (`UNIQUE NULL`), `caminhoFoto`, `maeDesconhecida`, `paiDesconhecido`, `situacaoRua`, endereço completo | Cadastro mestre da pessoa acolhida |
| `tbFichaMedica` | `idFichaMedica` | `idAcolhido` (FK), `dataRegistro`, `tipoSanguineo`, `alergias` / `dependencias` / `relevanciasClinicas` (JSON text) | Histórico clínico e tags de alerta |
| `tbDocumentoAcolhido` | `idDocumentoAcolhido` | `idAcolhido` (FK), `tipoDocumento` (ENUM), `numeroDocumento`, `caminhoArquivo`, `mimeType`, `tamanhoBytes`, `dataValidade` | Repositório privado de documentos pessoais |
| `tbBloco` | `idBloco` | `nomeBloco` (`UNIQUE`), `ativo` | Blocos/alas da estrutura física |
| `tbQuarto` | `idQuarto` | `idBloco` (FK), `numeroQuarto`, `UNIQUE (idBloco, numeroQuarto)`, `ativo` | Quartos por bloco |
| `tbLeito` | `idLeito` | `idQuarto` (FK), `numeroLeito`, `UNIQUE (idQuarto, numeroLeito)`, `statusLeito` (`Ativo`/`Manutenção`/`Inativo`) | Leitos individuais gerenciáveis |
| `tbAcolhimento` | `idAcolhimento` | `idAcolhido` (FK), `dataEntrada`, `dataSaida` (`NULL` = ativo), `inventarioPertences` (JSON), `inventarioSaida` (JSON NULL), `processoJudicial` | Ciclos de admissão e desligamento |
| `tbAcomodacaoAcolhido` | `idAcomodacao` | `idAcolhimento` (FK), `idLeito` (FK), `inicioEm`, `fimEm` (`NULL` = vigente), `blocoSnapshot`, `quartoSnapshot`, `leitoSnapshot` | Alocação vigente e histórico imutável de leitos |
| `tbVisitanteAutorizacao` | `idAutorizacao` | `idAcolhido` (FK), `nomeVisitante`, `documento`, `parentescoVinculo`, `tipoPermissao`, `motivoObservacao`, `ativo` | Lista branca (autorizados) e lista de bloqueio judicial |
| `tbVisitaAcolhido` | `idVisita` | `idAcolhimento` (FK), `idAcolhido` (FK), `nomeVisitante`, `dataHoraEntrada`, `dataHoraSaida`, `situacaoVisita` | Registro de entrada/saída e tentativas bloqueadas |
| `tbSaidaTemporaria` | `idSaidaTemporaria` | `idAcolhimento` (FK), `idAcolhido` (FK), `motivoSaida` (ENUM), `destino`, `acompanhanteResponsavel`, `previsaoRetorno`, `dataHoraRetorno`, `statusSaida` | Controle de portaria para saídas externas e evasões |

---

# 3. Fluxos Técnicos e Regras de Negócio Críticas

## 3.1 Storage Privado e Entrega Autenticada

Nenhum arquivo sensível de acolhidos é exposto diretamente por URL estática pública:

- **Fotos (`uploads/acolhidos/`):** salvas via `auth/acolhido-fotos.php` (validação MIME real via `finfo`, limite 5 MB, nome aleatório `random_bytes`) e entregues por `auth/acolhido-foto.php?id=<idAcolhido>`, que exige sessão válida e permissão no módulo.
- **Documentos Pessoais (`uploads/documentos-acolhidos/`):** salvos via `auth/acolhido-documentos.php` (PDF, JPEG, PNG ou WebP até 10 MB) e entregues por `auth/acolhido-documento.php?id=<idDocumentoAcolhido>` com `Content-Disposition: inline` (padrão para o modal visualizador) ou `attachment` quando `?download=1`.

## 3.2 Linha do Tempo AJAX e Prontuário Consolidado PDF

- **Linha do Tempo (`POST acao=buscarLinhaDoTempo` em `acolhidos.php`):** consulta em tempo real todos os acolhimentos do `idAcolhido`, calcula permanência acumulada, agrega o histórico de `tbAcomodacaoAcolhido` por estadia (utilizando os snapshots imutáveis) e devolve JSON consumido pelo modal `#modalLinhaDoTempoAcolhido` — que também renderiza links diretos para abrir os Termos de Entrada/Desligamento.
- **Prontuário Consolidado (`prontuario-acolhido.php`):** utiliza GD (`imagecreatetruecolor` + `imagecopyresampled`) para aplicar recorte central proporcional **3:4** na foto do acolhido antes de embutir como Data URI no Dompdf (evitando qualquer distorção, pois Dompdf ignora `object-fit: cover`). Serve `inline` por padrão para o modal e força download com `?download=1`.

## 3.3 Acolhimento, Inventário de Saída e Baixa Automática de Leito

- **Persistência JSON de Pertences:** tanto `inventarioPertences` (entrada) quanto `inventarioSaida` (desligamento) são serializados em JSON de objetos `{item, quantidade, estado}`. O botão **Importar itens da entrada** na UI lê os itens de entrada via dataset/JS e popula dinamicamente o formulário de saída para conferência item a item.
- **Transação de Desligamento:** ao salvar um `tbAcolhimento` com `dataSaida` preenchida, a operação executa em transação SQL e encerra automaticamente qualquer registro aberto em `tbAcomodacaoAcolhido` (`SET fimEm = CURRENT_TIMESTAMP WHERE idAcolhimento = :id AND fimEm IS NULL`).
- **Termos (`termo-acolhimento.php`):** exige `tipo=entrada` ou `tipo=desligamento`; no desligamento valida que `dataSaida IS NOT NULL` (retornando HTTP 409 caso contrário) e exibe a tabela de conferência dos itens levados na saída acompanhada da tabela de referência do inventário de entrada.

## 3.4 Mapa Visual de Acomodações (Drag-and-Drop Transacional)

- **Endpoint AJAX (`POST acao=moverMapa` em `acomodacoes-acolhidos.php`):**
  1. Valida CSRF (`appValidateCsrf()`) e abre transação (`$pdo->beginTransaction()`).
  2. Executa `SELECT ... FOR UPDATE` no acolhimento (`dataSaida IS NULL`) e no leito de destino (verificando `bloco.ativo = 1`, `quarto.ativo = 1` e `leito.statusLeito = 'Ativo'`).
  3. Verifica com `FOR UPDATE` se o leito de destino está livre (`fimEm IS NULL`), impedindo condição de corrida entre dois operadores simultâneos.
  4. Encerra a acomodação anterior do acolhido (se existir transferência) e insere o novo registro em `tbAcomodacaoAcolhido` gravando `blocoSnapshot`, `quartoSnapshot` e `leitoSnapshot`.
  5. Registra auditoria detalhada e devolve JSON para atualização imediata da interface.

## 3.5 Portaria: Restrições Judiciais, Atrasos e Etiquetas Térmicas

- **Dupla barreira contra visitantes restritos (`controle-visitas.php`):**
  1. **Front-end (preventivo):** ao mudar o select de acolhido, dispara `POST acao=buscarAutorizacoesAcolhido` e exibe imediatamente os restritos em destaque vermelho e os autorizados como chips clicáveis.
  2. **Back-end (obrigatório):** antes de inserir ou atualizar uma visita com situação diferente de `Bloqueada / Recusada`, compara nome normalizado (`mb_strtolower`) e documento sanitizado contra `tbVisitanteAutorizacao` (`tipoPermissao = 'Restrito / Proibido' AND ativo = 1`), lançando `InvalidArgumentException` se houver correspondência.
- **Cálculo de Atraso (`saidas-temporarias.php` e `dashboard-gestao-acolhidos.php`):** uma saída com `statusSaida = 'Fora da casa'` e `previsaoRetorno < NOW()` é classificada em tempo real como **Atrasada**, subindo em prioridade na ordenação e acionando alertas vermelhos na tabela, nos KPIs e no card **Portaria em tempo real** da Dashboard.
- **Gerador de Etiquetas Térmicas (`etiqueta-portaria.php`):**
  - Recebe `tipo=visita|saida`, `id=<int>`, `tam=80x50|100x60|58x40|80x80` e opcionalmente `formato=pdf&download=1`.
  - **Modo HTML/Print:** define `@page { size: Wmm Hmm; margin: 0; }` e tipografia escalada proporcionalmente por faixa de largura, garantindo impressão vetorial de alto contraste (preto `#000` sobre branco `#fff`) via `iframe.contentWindow.print()`.
  - **Modo PDF:** renderiza versão em tabela compatível com Dompdf usando `setPaper([0, 0, ($w / 25.4) * 72, ($h / 25.4) * 72])` para gerar o PDF nas dimensões milimétricas exatas da bobina.
  - **Abertura automática:** após `INSERT` bem-sucedido de nova visita (não bloqueada) ou nova saída (*Fora da casa*), o redirect inclui `&etiqueta=<novoId>`, que abre o modal `#modalEtiquetaPortaria` automaticamente, carrega o último tamanho salvo em `localStorage` (`elo_etiqueta_tamanho`) e limpa o parâmetro da URL com `history.replaceState`.

---

# 4. Motor de Relatórios Configuráveis

Todos os 9 arquivos em `pages/gestao-acolhidos/relatorios/` definem declarativamente o array `$reportConfig` e delegam renderização, filtros, ordenação, agrupamento e geração de PDF ao motor compartilhado `components/gestao-acolhidos/relatorio-engine.php`. Para adicionar um novo filtro ou coluna a qualquer relatório do módulo, basta editar as chaves `filters`, `columns`, `orderOptions` e `groupOptions` do respectivo arquivo de configuração — sem duplicar código de HTML ou Dompdf.

---

# 5. Catálogo RBAC, Auditoria e Tema Escuro

- **Descoberta Automática (`auth/access.php`):** todas as páginas em `pages/gestao-acolhidos/` são catalogadas por `appPageCatalog()` com rótulos acentuados em `$pageNames`. Páginas auxiliares de impressão/documento (`prontuario-acolhido.php`, `termo-acolhimento.php`, `etiqueta-portaria.php` e `relatorios/fichas-medicas.php`) têm `mostrarNoMenu = false` e reutilizam a permissão da tela principal correspondente.
- **Auditoria Global:** ações críticas (`criar`, `editar`, `excluir`, movimentação de mapa, encerramento de visita, baixa de retorno e exportações) gravam eventos estruturados em `tbLogAuditoria` (com espelhamento automático em `logs/auditoria-AAAA-MM.log`).
- **Tema Claro/Escuro:** `navbar-gestaoacolhidos.php` inclui `components/personal-settings-modal.php`, garantindo que `assets/css/theme-dark.css` (restrito a `@media screen`) funcione em todo o módulo sem afetar a impressão de etiquetas térmicas ou documentos PDF.
