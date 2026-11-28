---
title: Manual do Usuário — Módulo Gestão de Acolhidos
subtitle: Guia Prático de Operação: Prontuário, Estrutura Física, Acolhimentos, Mapa de Leitos, Visitas, Saídas Temporárias, Etiquetas Térmicas e Relatórios
module: Módulo Gestão de Acolhidos · Manual do Usuário
system: Sistema Elo — Gerenciamento de Casas de Acolhimento
author: João Felipe
version: 1.0
date: 28/11/2026
toc_heading: Conteúdo do Manual
---

# 1. Visão Geral do Módulo Gestão de Acolhidos

O **Módulo Gestão de Acolhidos** centraliza toda a rotina assistencial, cadastral, estrutural e de portaria ligada às pessoas acolhidas na instituição. Ele acompanha o ciclo de vida completo do acolhido — desde o cadastro pessoal (com foto por upload ou webcam, ficha médica e documentos pessoais) até a admissão formal com termo e inventário de pertences, alocação visual em leitos por arrastar e soltar, controle diário de visitas (com restrições judiciais e etiqueta adesiva), saídas temporárias (com alerta de atraso e etiqueta de emergência), desligamento com conferência dos bens levados, linha do tempo de estadias, prontuário consolidado e relatórios configuráveis em PDF.

## 1.1 Organização do Menu

As telas do Módulo Gestão de Acolhidos estão organizadas em quatro grupos no menu lateral:

| Grupo | Telas Disponíveis | Finalidade Principal |
| --- | --- | --- |
| **Dashboards** | Dashboard Gestão de Acolhidos | Painel gerencial em tempo real com ocupação, admissões × saídas, portaria, alertas clínicos e aniversariantes |
| **Cadastros** | Acolhidos (com Fichas Médicas, Documentos Pessoais, Linha do Tempo e Prontuário PDF), Blocos, Quartos, Leitos | Manter o cadastro integral dos acolhidos e a estrutura física de acomodação da casa |
| **Movimentações** | Acolhimentos (com Termos de Entrada/Saída), Acomodações dos Acolhidos (Mapa Visual), Controle de Visitas (com Etiqueta Térmica), Saídas Temporárias (com Etiqueta de Emergência) | Conduzir entradas, saídas, trocas de leito e controle seguro de portaria |
| **Relatórios** | Acolhidos, Acolhimentos, Blocos, Quartos, Leitos, Acomodações dos Acolhidos, Controle de Visitas, Saídas Temporárias *(além de Fichas Médicas)* | Gerar listagens filtradas, agrupadas e personalizadas em PDF |

## 1.2 Padrões de Uso e Segurança

- **Abas Pesquisa e Manutenção:** os cadastros e movimentações mantêm uma aba **Pesquisa** (com filtro instantâneo e paginação configurável de **10, 25, 50 ou 100** linhas) e uma aba **Manutenção** para inclusão e alteração.
- **Visualização na Mesma Aba:** documentos anexados, prontuário PDF, termos de entrada/desligamento, linha do tempo e etiquetas térmicas abrem em janelas internas (modais), preservando a sessão isolada por aba (`tabToken`).
- **Auditoria e Permissões:** toda ação de criação, edição, exclusão, alocação de leito e exportação de relatório é registrada automaticamente no Log de Auditoria do sistema e respeita o perfil de acesso do usuário.

> **Dica de Acesso:** a visibilidade de cada tela no menu lateral depende das permissões marcadas para o seu perfil em **Geral → Cadastros → Perfis de Acesso**.

---

# 2. Fluxo Recomendado de Operação

Para operar o módulo com máxima segurança e organização no dia a dia da casa, siga esta sequência recomendada:

```text
[1. Estrutura Física]   Blocos → Quartos → Leitos
          │             (cadastre a capacidade física uma única vez)
          ▼
[2. Cadastro Completo]  Acolhidos → Foto (upload/webcam) + Ficha Médica + Documentos Pessoais
          │             (base do Prontuário Consolidado)
          ▼
[3. Admissão Formal]    Acolhimentos → Registrar entrada + Inventário de Pertences → Termo de Entrada PDF
          ▼
[4. Acomodação]         Acomodações dos Acolhidos → Arrastar o acolhido sem leito para um leito livre
          ▼
[5. Rotina de Portaria] Controle de Visitas (regras de autorização/restrição + etiqueta VISITANTE)
          │             Saídas Temporárias (previsão de retorno + etiqueta de identificação/emergência)
          ▼
[6. Desligamento]       Acolhimentos → Dar saída → Importar/conferir itens levados → Termo de Saída PDF
```

---

# 3. Dashboard Gestão de Acolhidos

**Caminho no menu:** `Gestão de Acolhidos → Dashboards → Dashboard Gestão de Acolhidos`

O painel reúne em uma única visão o estado atual da casa de acolhimento, adaptando atalhos e alertas de portaria conforme as permissões do perfil logado.

## 3.1 Indicadores de Topo (KPIs)

| Card | Informação Exibida |
| --- | --- |
| **Acolhidos Ativos** | Total atualmente acolhido, total histórico cadastrado e tempo médio de permanência em dias |
| **Ocupação de Leitos** | Taxa percentual de ocupação (com destaque vermelho acima de 90%), leitos ocupados/operacionais, livres e em manutenção |
| **Sem Leito Alocado** | Sinaliza em âmbar quando há acolhidos ativos aguardando definição de cama/leito |
| **Movimento no Mês** | Comparativo rápido de admissões (`+`) e desligamentos (`−`) do mês corrente |

## 3.2 Painéis Operacionais e Alertas

- **Gráfico Admissões × Desligamentos (6 meses):** barras comparativas dos últimos seis meses para acompanhar sazonalidade e rotatividade.
- **Ocupação por Bloco:** barras individuais por bloco físico, mostrando ocupados, livres e leitos em manutenção.
- **Portaria em Tempo Real:** destaca **Acolhidos fora da casa agora** (com selos vermelhos de **Atrasado** e **Evasão**) e **Visitas em andamento** no momento, com acesso direto à portaria.
- **Aguardando Leito:** exibido automaticamente sempre que existir acolhido ativo ainda sem leito, com atalho direto para o Mapa de Acomodações.
- **Alertas Clínicos:** resume alergias, dependências, relevâncias clínicas e aponta quantos acolhidos ativos ainda não possuem ficha médica cadastrada.
- **Aniversariantes do Mês:** lista os acolhidos ativos que fazem aniversário no mês (com selo **Hoje!** na data exata).
- **Documentação e Acesso Rápido:** indicadores de cobertura documental e de fichas médicas acompanhados de atalhos rápidos respeitando permissões.

---

# 4. Cadastros do Módulo

## 4.1 Acolhidos, Fichas Médicas, Documentos, Linha do Tempo e Prontuário

**Caminho no menu:** `Gestão de Acolhidos → Cadastros → Acolhidos`

Na aba **Manutenção**, o cadastro é organizado em **três subabas**:

1. **Dados do Acolhido:**
   - Nome completo, data de nascimento, sexo, estado civil, CPF (com validação de dígitos), RG, nome da mãe e do pai (com caixas *"Mãe desconhecida"* e *"Pai desconhecido"*), telefone, escolaridade, situação de moradia/rua e endereço com preenchimento automático via **ViaCEP**.
   - **Foto do Acolhido:** aceita upload (JPEG, PNG ou WebP até 5 MB) ou **captura direta pela webcam** do computador/notebook.
2. **Fichas Médicas:**
   - Permite manter o histórico de fichas médicas do acolhido com data do registro, tipo sanguíneo e tags livres para **Alergias**, **Dependências** e **Relevâncias Clínicas** (além de observações gerais). Os alertas cadastrados aparecem automaticamente no Dashboard e no Prontuário Consolidado.
3. **Documentos Pessoais:**
   - Armazena digitalizações privadas de documentos do acolhido (RG, CPF, Certidão de Nascimento, Cartão SUS, CadÚnico, Laudo Médico, Ofício/Decisão Judicial, Comprovante de Residência, Outro) em PDF ou imagem (até 10 MB).
   - Permite informar número do documento, órgão emissor, data de emissão/validade e abrir a visualização imediatamente no modal interno sem sair da tela.

### Ações Rápidas na Listagem de Acolhidos

Na aba **Pesquisa**, cada acolhido conta com ações dedicadas:

- **Linha do tempo:** abre o modal cronológico completo de todos os acolhimentos do indivíduo, exibindo total de passagens, dias acumulados na casa, situação atual, datas de entrada/saída, motivos, histórico detalhado de leitos ocupados em cada estadia e acesso direto aos Termos de Entrada e Desligamento.
- **Prontuário (PDF):** abre o **Prontuário Consolidado do Acolhido** em PDF pronto para visualização, impressão ou download — reunindo foto 3:4, dados cadastrais e filiação, resumo da última ficha médica, histórico de acolhimentos e acomodações e relação dos documentos pessoais anexados.

## 4.2 Estrutura Física: Blocos, Quartos e Leitos

| Tela | Caminho no Menu | Finalidade e Regras |
| --- | --- | --- |
| **Blocos** | `Cadastros → Blocos` | Define alas, pavilhões ou casas (ex.: *Bloco Feminino*, *Bloco Masculino*, *Ala Idosos*), podendo ser ativados ou inativados |
| **Quartos** | `Cadastros → Quartos` | Vincula quartos/enfermarias a um bloco, com identificação única por bloco e status ativo/inativo |
| **Leitos** | `Cadastros → Leitos` | Cadastra cada cama/leito vinculado a um quarto com status **Ativo**, **Manutenção** ou **Inativo** (somente leitos ativos aceitam alocação) |

---

# 5. Movimentações Operacionais

## 5.1 Acolhimentos, Inventário de Saída e Termos em PDF

**Caminho no menu:** `Gestão de Acolhidos → Movimentações → Acolhimentos`

Controla formalmente cada período de permanência de um acolhido na instituição, desde a admissão até o desligamento.

### Admissão e Termo de Entrada

- Selecione o acolhido pela busca dinâmica, informe data de entrada, motivo da entrada, processo/responsável judicial (quando aplicável), observações e preencha o **Inventário de Pertences na Entrada** (descrição, quantidade e estado/observação de cada item trazido).
- O botão **Termo entrada** (disponível na listagem e na edição) gera o PDF formal com cabeçalho institucional, dados do acolhido, tabela de conferência dos pertences recebidos e campos de assinatura do acolhido e da equipe.

### Fluxo de Desligamento (*Dar saída*) e Termo de Saída

1. Na tabela de acolhimentos em andamento, clique em **Dar saída** para abrir o registro posicionado diretamente na seção de desligamento.
2. Informe a **Data de saída**, o **Motivo da saída** e registre o **Inventário de Itens Levados na Saída**.
3. Utilize o botão **Importar itens da entrada** para copiar em 1 clique os pertences cadastrados na admissão e ajustar o que está sendo devolvido, além dos atalhos rápidos (*Documentos pessoais*, *Roupas e calçados*, *Medicamentos*, *Celular / carregador*).
4. Ao salvar a saída, a acomodação vigente do acolhido no leito é **encerrada automaticamente**, liberando a cama no Mapa de Acomodações.
5. Clique em **Termo saída** para emitir o Termo de Desligamento em PDF com o tempo total de permanência, checklist dos itens devolvidos, referência dos pertences originais da entrada e campos de assinatura.

## 5.2 Mapa Visual de Acomodações (Leitos)

**Caminho no menu:** `Gestão de Acolhidos → Movimentações → Acomodações dos Acolhidos`

Apresenta a planta visual dos blocos, quartos e leitos da casa em tempo real:

- **Fila de Acolhidos sem Leito:** barra no topo listando todos os acolhidos ativos que ainda aguardam cama (com foto e data de entrada).
- **Alocação por Arrastar e Soltar (*Drag-and-Drop*):** arraste um acolhido da fila para qualquer leito **Livre** para alocá-lo instantaneamente.
- **Transferência Rápida:** arraste um acolhido já alocado de um leito ocupado para outro leito **Livre** para transferi-lo com registro automático no histórico.
- **Filtros e Atualização:** filtre visualmente por *Todos*, *Livres*, *Ocupados* ou *Manutenção/Inativos*, e utilize o botão **Atualizar** no cabeçalho para recarregar o estado do mapa a qualquer momento.
- **Histórico Preservado:** a aba de pesquisa preserva todas as alocações passadas e vigentes, mantendo o registro original de bloco, quarto e leito mesmo que a estrutura física seja renomeada no futuro.

## 5.3 Controle de Visitas e Etiqueta Térmica de Visitante

**Caminho no menu:** `Gestão de Acolhidos → Movimentações → Controle de Visitas`

Gerencia o acesso de familiares, amigos e representantes aos acolhidos ativos com segurança preventiva.

### Autorizações e Restrições Judiciais

- Na subaba **Autorizações e Restrições**, cadastre previamente pessoas **Autorizadas** (para agilizar a recepção) e pessoas **Restritas / Proibidas** (ex.: medida protetiva ou determinação judicial, informando o motivo).
- Ao selecionar o acolhido na subaba **Registrar Visita**, o sistema exibe imediatamente um **alerta vermelho destacado** se houver pessoas restritas e chips clicáveis com os visitantes autorizados para autopreenchimento em 1 clique.
- Caso o operador tente salvar uma visita normal para uma pessoa na lista de restrição (por nome ou documento), o sistema **bloqueia o salvamento** e orienta que tentativas impedidas sejam registradas com a situação **Bloqueada / Recusada**.

### Etiqueta Térmica de Visitante e Encerramento

- Assim que uma nova visita é registrada (exceto bloqueadas), o sistema abre automaticamente o modal de **Etiqueta Térmica — Visitante**, pronta para impressão em papel adesivo (para fixar no peito).
- A etiqueta exibe em alto contraste preto/branco: faixa **VISITANTE**, código de protocolo, nome do visitante, acolhido visitado, vínculo/parentesco, data/hora de entrada e nome da instituição.
- Escolha entre **4 tamanhos térmicos** (`80 × 50 mm`, `100 × 60 mm`, `58 × 40 mm` e `80 × 80 mm` — preferência salva automaticamente), imprima diretamente ou baixe o PDF nas dimensões exatas. Também pode ser reimpressa pelo botão **Etiqueta** na tabela.
- Na listagem de visitas, clique em **Encerrar** para registrar automaticamente o horário de saída do visitante em 1 clique.

## 5.4 Saídas Temporárias (Portaria) e Etiqueta de Identificação

**Caminho no menu:** `Gestão de Acolhidos → Movimentações → Saídas Temporárias`

Controla todas as saídas temporárias de acolhidos ativos (*Escola / Curso*, *Trabalho*, *Consulta / Exame Médico*, *Audiência / Compromisso Legal*, *Passeio / Visita Familiar*, *Atividade Externa*, *Evasão / Fuga* ou *Outro*).

### Registro, Alertas de Atraso e Baixa de Retorno

- Informe o acolhido ativo, motivo, destino/local, acompanhante responsável, telefone de contato, data/hora de saída e previsão de retorno.
- Saídas cuja previsão de retorno já passou recebem destaque vermelho **Atrasado (Fora)** na listagem e no Dashboard; casos de **Evasão** ficam no topo da fila com alerta prioritário.
- Quando o acolhido retornar à casa, clique em **Retornou** na listagem para registrar o horário exato de chegada em 1 clique.

### Etiqueta Térmica de Identificação / Emergência

- Ao registrar uma nova saída (*Fora da casa*), o sistema abre automaticamente a **Etiqueta Térmica — Identificação de Saída**, pensada para o acolhido levar consigo caso se perca ou se desoriente.
- Exibe em alto contraste: cabeçalho **IDENTIFICAÇÃO · SAÍDA TEMPORÁRIA — EM CASO DE PERDA OU DESORIENTAÇÃO, ENTRE EM CONTATO**, telefone principal da instituição em destaque, nome do acolhido, nome e endereço completo da instituição, acompanhante/contato adicional (quando informado), data/hora da saída e previsão de retorno.
- Suporta os mesmos 4 tamanhos térmicos e pode ser reimpressa a qualquer momento pelo botão **Etiqueta**.

> **Dica para Impressora Térmica:** na janela de impressão do navegador, selecione sua impressora térmica (Zebra, Elgin, Argox, Bematech etc.) e mantenha **Margens: Nenhuma** e **Escala: 100%**. Certifique-se de que o telefone e o endereço da instituição estejam cadastrados em **Engrenagem → Informações da Instituição**.

---

# 6. Relatórios Configuráveis em PDF

**Caminho no menu:** `Gestão de Acolhidos → Relatórios`

Todos os relatórios do módulo utilizam um motor padronizado altamente personalizável:

| Relatório | Principais Filtros e Finalidade |
| --- | --- |
| **Acolhidos** | Filtro por nome, CPF, sexo, estado civil, situação de rua e data de nascimento; ideal para censo cadastral |
| **Fichas Médicas** | Filtro por acolhido, tipo sanguíneo, alergias, dependências e período do registro clínico |
| **Acolhimentos** | Filtro por acolhido, status (em andamento/encerrado), motivo de entrada/saída e período |
| **Blocos / Quartos / Leitos** | Conferência da capacidade estrutural, status operacional e leitos em manutenção |
| **Acomodações dos Acolhidos** | Histórico ou mapa atual de ocupação por bloco, quarto, leito e acolhido |
| **Controle de Visitas** | Filtro por acolhido, visitante/vínculo, situação (*Em andamento*, *Encerrada*, *Bloqueada*) e período |
| **Saídas Temporárias** | Filtro por acolhido, destino/acompanhante, motivo, situação (incluindo *Em atraso*) e período |

Em qualquer relatório, você pode escolher **quais colunas incluir**, definir **ordenação**, **agrupamento com totalizadores**, **estilo zebra**, **tamanho do papel** (A4, Carta, Ofício), **orientação** (Retrato/Paisagem), **margens** e **baixar o PDF pronto** ou imprimir diretamente.

---

# 7. Perguntas Frequentes (FAQ)

### Posso dar saída de um acolhido sem desocupar o leito antes?

Sim. Ao registrar a data de saída em **Acolhimentos**, o sistema encerra automaticamente a ocupação vigente no leito e o libera no Mapa de Acomodações.

### Onde o sistema busca o telefone e o endereço que saem na etiqueta de Saída Temporária e nos Termos?

Nos dados cadastrados pelo administrador em **Engrenagem (barra superior) → Informações da Instituição**. Se o telefone da instituição não estiver preenchido, a etiqueta usa automaticamente o telefone de contato informado na própria saída.

### Se um visitante tiver restrição judicial, consigo registrar que ele tentou entrar?

Sim. Basta selecionar a situação **Bloqueada / Recusada** no formulário de visita — assim a tentativa fica documentada no histórico e no relatório para fins judiciais, sem gerar etiqueta de entrada.

### É possível imprimir as etiquetas se a instituição ainda não tiver impressora térmica?

Sim. Tanto o botão **Imprimir etiqueta** quanto **Baixar PDF** funcionam em impressoras comuns (jato de tinta ou laser), permitindo recortar ou imprimir em folhas adesivas.
