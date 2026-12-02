CREATE TABLE IF NOT EXISTS tbPerfilAcesso (
    idPerfil INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomePerfil VARCHAR(100) NOT NULL,
    permissoes JSON NOT NULL,
    administradorGlobal TINYINT(1) NOT NULL DEFAULT 0,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idPerfil),
    UNIQUE KEY uq_tbPerfilAcesso_nomePerfil (nomePerfil)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbUsuario (
    idUsuario INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomeCompleto VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL,
    login VARCHAR(80) NOT NULL,
    senhaHash VARCHAR(255) NOT NULL,
    idPerfil INT UNSIGNED NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    bloqueado TINYINT(1) NOT NULL DEFAULT 0,
    forcarTrocaSenha TINYINT(1) NOT NULL DEFAULT 0,
    tempoExpiracaoSessao SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    tema ENUM('claro', 'escuro') NOT NULL DEFAULT 'claro',
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idUsuario),
    UNIQUE KEY uq_tbUsuario_email (email),
    UNIQUE KEY uq_tbUsuario_login (login),
    KEY idx_tbUsuario_idPerfil (idPerfil),
    CONSTRAINT fk_tbUsuario_tbPerfilAcesso
        FOREIGN KEY (idPerfil) REFERENCES tbPerfilAcesso (idPerfil)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbCategoriaLancamentos(
    idCategoria INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomeCategoria VARCHAR(100) NOT NULL,
    naturezaCategoria ENUM('Entrada', 'Saída') NOT NULL,
    descricaoCategoria VARCHAR(255) NULL,
    statusCategoria TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idCategoria),
    UNIQUE KEY uq_tbCategoriaLancamentos_nomeNatureza (nomeCategoria, naturezaCategoria),
    KEY idx_tbCategoriaLancamentos_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbCategoriaLancamentos_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbCategoriaLancamentos_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbCategoriaLancamentos_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbFonteRecurso (
    idFonte INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomeFonte VARCHAR(100) NOT NULL,
    descricaoFonte VARCHAR(255) NULL,
    statusFonte TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idFonte),
    UNIQUE KEY uq_tbFonteRecurso_nomeFonte (nomeFonte),
    KEY idx_tbFonteRecurso_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbFonteRecurso_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbFonteRecurso_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbFonteRecurso_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbInformacoesInstituicao (
    idInformacoes TINYINT UNSIGNED NOT NULL,
    cnpj VARCHAR(14) NULL,
    razaoSocial VARCHAR(150) NULL,
    nomeFantasia VARCHAR(150) NULL,
    email VARCHAR(190) NULL,
    telefone VARCHAR(30) NULL,
    cep VARCHAR(8) NULL,
    logradouro VARCHAR(150) NULL,
    numero VARCHAR(20) NULL,
    complemento VARCHAR(100) NULL,
    bairro VARCHAR(100) NULL,
    cidade VARCHAR(100) NULL,
    uf CHAR(2) NULL,
    camposEnderecoViaCep JSON NULL,
    site VARCHAR(255) NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idInformacoes)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbFormaPagamento (
    idFormaPagamento INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomeFormaPagamento VARCHAR(100) NOT NULL,
    descricaoFormaPagamento VARCHAR(255) NULL,
    statusFormaPagamento TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idFormaPagamento),
    UNIQUE KEY uq_tbFormaPagamento_nomeFormaPagamento (nomeFormaPagamento),
    KEY idx_tbFormaPagamento_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbFormaPagamento_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbFormaPagamento_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbFormaPagamento_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbFornecedorPrestador (
    idFornecedorPrestador INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tipoPessoa ENUM('fisica', 'juridica') NOT NULL,
    documento VARCHAR(14) NOT NULL,
    nomeRazaoSocial VARCHAR(150) NOT NULL,
    nomeFantasia VARCHAR(150) NULL,
    nomeContato VARCHAR(150) NULL,
    email VARCHAR(190) NULL,
    telefone VARCHAR(20) NULL,
    observacoes VARCHAR(255) NULL,
    statusFornecedor TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idFornecedorPrestador),
    UNIQUE KEY uq_tbFornecedorPrestador_documento (documento),
    KEY idx_tbFornecedorPrestador_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbFornecedorPrestador_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbFornecedorPrestador_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbFornecedorPrestador_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbDoadorContribuinte (
    idDoadorContribuinte INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tipoPessoa ENUM('fisica', 'juridica') NOT NULL,
    documento VARCHAR(14) NOT NULL,
    nomeRazaoSocial VARCHAR(150) NOT NULL,
    nomeFantasia VARCHAR(150) NULL,
    email VARCHAR(190) NULL,
    telefone VARCHAR(20) NULL,
    cep VARCHAR(8) NULL,
    logradouro VARCHAR(150) NULL,
    numero VARCHAR(20) NULL,
    complemento VARCHAR(100) NULL,
    bairro VARCHAR(100) NULL,
    cidade VARCHAR(100) NULL,
    uf CHAR(2) NULL,
    observacoes VARCHAR(255) NULL,
    statusDoador TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idDoadorContribuinte),
    UNIQUE KEY uq_tbDoadorContribuinte_documento (documento),
    KEY idx_tbDoadorContribuinte_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbDoadorContribuinte_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbDoadorContribuinte_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbDoadorContribuinte_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbLancamentoFinanceiro (
    idLancamento INT UNSIGNED NOT NULL AUTO_INCREMENT,
    dataLancamento DATE NOT NULL,
    descricaoLancamento VARCHAR(255) NOT NULL,
    valorLancamento DECIMAL(14,2) UNSIGNED NOT NULL,
    statusLancamento ENUM('Pendente', 'Efetivado') NOT NULL DEFAULT 'Pendente',
    idCategoria INT UNSIGNED NOT NULL,
    idFonte INT UNSIGNED NULL,
    idFormaPagamento INT UNSIGNED NULL,
    idFornecedorPrestador INT UNSIGNED NULL,
    idDoadorContribuinte INT UNSIGNED NULL,
    observacoes VARCHAR(255) NULL,
    caminhoComprovante VARCHAR(255) NULL,
    nomeOriginalComprovante VARCHAR(255) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idLancamento),
    KEY idx_tbLancamentoFinanceiro_data_status (dataLancamento, statusLancamento),
    KEY idx_tbLancamentoFinanceiro_idCategoria_data (idCategoria, dataLancamento),
    KEY idx_tbLancamentoFinanceiro_idFonte (idFonte),
    KEY idx_tbLancamentoFinanceiro_idFormaPagamento (idFormaPagamento),
    KEY idx_tbLancamentoFinanceiro_idFornecedorPrestador (idFornecedorPrestador),
    KEY idx_tbLancamentoFinanceiro_idDoadorContribuinte (idDoadorContribuinte),
    KEY idx_tbLancamentoFinanceiro_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbLancamentoFinanceiro_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT chk_tbLancamentoFinanceiro_valor CHECK (valorLancamento > 0),
    CONSTRAINT fk_tbLancamentoFinanceiro_categoria
        FOREIGN KEY (idCategoria) REFERENCES tbCategoriaLancamentos (idCategoria)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLancamentoFinanceiro_fonte
        FOREIGN KEY (idFonte) REFERENCES tbFonteRecurso (idFonte)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLancamentoFinanceiro_formaPagamento
        FOREIGN KEY (idFormaPagamento) REFERENCES tbFormaPagamento (idFormaPagamento)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLancamentoFinanceiro_fornecedorPrestador
        FOREIGN KEY (idFornecedorPrestador) REFERENCES tbFornecedorPrestador (idFornecedorPrestador)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLancamentoFinanceiro_doadorContribuinte
        FOREIGN KEY (idDoadorContribuinte) REFERENCES tbDoadorContribuinte (idDoadorContribuinte)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLancamentoFinanceiro_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLancamentoFinanceiro_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbMetaOrcamentaria (
    idMetaOrcamentaria INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ano SMALLINT UNSIGNED NOT NULL,
    mes TINYINT UNSIGNED NOT NULL,
    valorOrcado DECIMAL(14,2) UNSIGNED NOT NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idMetaOrcamentaria),
    UNIQUE KEY uq_tbMetaOrcamentaria_ano_mes (ano, mes),
    KEY idx_tbMetaOrcamentaria_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbMetaOrcamentaria_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT chk_tbMetaOrcamentaria_mes CHECK (mes BETWEEN 1 AND 12),
    CONSTRAINT chk_tbMetaOrcamentaria_valor CHECK (valorOrcado >= 0),
    CONSTRAINT fk_tbMetaOrcamentaria_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbMetaOrcamentaria_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbAcolhido (
    idAcolhido INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomeCompleto VARCHAR(150) NOT NULL,
    cpf CHAR(11) NULL,
    rg VARCHAR(30) NULL,
    dataNascimento DATE NOT NULL,
    sexo ENUM('Feminino', 'Masculino', 'Outro', 'Não informado') NOT NULL DEFAULT 'Não informado',
    nomeMae VARCHAR(150) NULL,
    maeDesconhecida TINYINT(1) NOT NULL DEFAULT 0,
    nomePai VARCHAR(150) NULL,
    paiDesconhecido TINYINT(1) NOT NULL DEFAULT 0,
    caminhoFoto VARCHAR(255) NULL,
    moradorRua TINYINT(1) NOT NULL DEFAULT 0,
    localMoradia VARCHAR(255) NULL,
    cep CHAR(8) NULL,
    logradouro VARCHAR(150) NULL,
    numero VARCHAR(20) NULL,
    complemento VARCHAR(100) NULL,
    bairro VARCHAR(100) NULL,
    cidade VARCHAR(100) NULL,
    uf CHAR(2) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idAcolhido),
    UNIQUE KEY uq_tbAcolhido_cpf (cpf),
    KEY idx_tbAcolhido_nomeCompleto (nomeCompleto),
    KEY idx_tbAcolhido_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbAcolhido_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbAcolhido_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbAcolhido_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbAcolhimento (
    idAcolhimento INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAcolhido INT UNSIGNED NOT NULL,
    dataEntrada DATE NOT NULL,
    dataSaida DATE NULL,
    motivoEntrada VARCHAR(500) NOT NULL,
    motivoSaida VARCHAR(500) NULL,
    inventarioPertences TEXT NOT NULL,
    inventarioSaida TEXT NULL,
    responsavelJudicial VARCHAR(150) NULL,
    parentescoResponsavel VARCHAR(80) NULL,
    documentoResponsavel VARCHAR(30) NULL,
    telefoneResponsavel VARCHAR(30) NULL,
    processoJudicial VARCHAR(100) NULL,
    observacoesGerais TEXT NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idAcolhimento),
    KEY idx_tbAcolhimento_acolhido_entrada (idAcolhido, dataEntrada, idAcolhimento),
    KEY idx_tbAcolhimento_dataSaida (dataSaida),
    KEY idx_tbAcolhimento_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbAcolhimento_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbAcolhimento_acolhido
        FOREIGN KEY (idAcolhido) REFERENCES tbAcolhido (idAcolhido)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbAcolhimento_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbAcolhimento_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbBloco (
    idBloco INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomeBloco VARCHAR(100) NOT NULL,
    descricao VARCHAR(255) NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idBloco),
    UNIQUE KEY uq_tbBloco_nomeBloco (nomeBloco),
    KEY idx_tbBloco_ativo (ativo),
    KEY idx_tbBloco_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbBloco_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbBloco_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbBloco_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbQuarto (
    idQuarto INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idBloco INT UNSIGNED NOT NULL,
    identificacaoQuarto VARCHAR(30) NOT NULL,
    descricao VARCHAR(255) NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idQuarto),
    UNIQUE KEY uq_tbQuarto_bloco_identificacao (idBloco, identificacaoQuarto),
    KEY idx_tbQuarto_bloco_ativo (idBloco, ativo),
    KEY idx_tbQuarto_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbQuarto_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbQuarto_bloco
        FOREIGN KEY (idBloco) REFERENCES tbBloco (idBloco)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbQuarto_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbQuarto_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbLeito (
    idLeito INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idQuarto INT UNSIGNED NOT NULL,
    identificacaoLeito VARCHAR(30) NOT NULL,
    statusLeito ENUM('Ativo', 'Manutenção', 'Inativo') NOT NULL DEFAULT 'Ativo',
    descricao VARCHAR(255) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idLeito),
    UNIQUE KEY uq_tbLeito_quarto_identificacao (idQuarto, identificacaoLeito),
    KEY idx_tbLeito_quarto_status (idQuarto, statusLeito),
    KEY idx_tbLeito_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbLeito_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbLeito_quarto
        FOREIGN KEY (idQuarto) REFERENCES tbQuarto (idQuarto)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLeito_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLeito_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbAcomodacaoAcolhido (
    idAcomodacao INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAcolhimento INT UNSIGNED NOT NULL,
    idLeito INT UNSIGNED NOT NULL,
    blocoSnapshot VARCHAR(100) NOT NULL,
    quartoSnapshot VARCHAR(30) NOT NULL,
    leitoSnapshot VARCHAR(30) NOT NULL,
    inicioEm DATETIME NOT NULL,
    fimEm DATETIME NULL,
    observacoes VARCHAR(500) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idAcomodacao),
    KEY idx_tbAcomodacaoAcolhido_acolhimento_inicio (idAcolhimento, inicioEm),
    KEY idx_tbAcomodacaoAcolhido_leito_fim (idLeito, fimEm),
    KEY idx_tbAcomodacaoAcolhido_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbAcomodacaoAcolhido_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbAcomodacaoAcolhido_acolhimento
        FOREIGN KEY (idAcolhimento) REFERENCES tbAcolhimento (idAcolhimento)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbAcomodacaoAcolhido_leito
        FOREIGN KEY (idLeito) REFERENCES tbLeito (idLeito)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbAcomodacaoAcolhido_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbAcomodacaoAcolhido_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbFichaMedica (
    idFichaMedica INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAcolhido INT UNSIGNED NOT NULL,
    tipoSanguineo ENUM('A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Não informado') NOT NULL DEFAULT 'Não informado',
    alergias TEXT NOT NULL,
    dependencias TEXT NOT NULL,
    relevanciasClinicas TEXT NOT NULL,
    dataRegistro DATE NOT NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idFichaMedica),
    KEY idx_tbFichaMedica_acolhido_data (idAcolhido, dataRegistro, idFichaMedica),
    KEY idx_tbFichaMedica_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbFichaMedica_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbFichaMedica_acolhido
        FOREIGN KEY (idAcolhido) REFERENCES tbAcolhido (idAcolhido)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbFichaMedica_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbFichaMedica_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbLogAuditoria (
    idLog BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    dataHora TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    idUsuario INT UNSIGNED NULL,
    loginInformado VARCHAR(80) NULL,
    modulo VARCHAR(50) NOT NULL,
    acao VARCHAR(50) NOT NULL,
    entidade VARCHAR(80) NULL,
    idRegistro VARCHAR(64) NULL,
    descricao VARCHAR(255) NOT NULL,
    detalhesJson JSON NULL,
    enderecoIp VARCHAR(45) NULL,
    userAgent VARCHAR(255) NULL,
    PRIMARY KEY (idLog),
    KEY idx_tbLogAuditoria_dataHora (dataHora),
    KEY idx_tbLogAuditoria_usuario_data (idUsuario, dataHora),
    KEY idx_tbLogAuditoria_modulo_acao (modulo, acao),
    CONSTRAINT fk_tbLogAuditoria_usuario
        FOREIGN KEY (idUsuario) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbColaborador (
    idColaborador INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomeCompleto VARCHAR(150) NOT NULL,
    cpf CHAR(11) NOT NULL,
    rg VARCHAR(30) NULL,
    dataNascimento DATE NULL,
    caminhoFoto VARCHAR(255) NULL,
    tipoVinculo ENUM('Colaborador', 'Voluntário', 'Estagiário', 'Terceirizado') NOT NULL DEFAULT 'Colaborador',
    cargoFuncao VARCHAR(100) NOT NULL,
    registroProfissional VARCHAR(50) NULL,
    turno ENUM('Manhã', 'Tarde', 'Noite', 'Integral', 'Plantão 12x36', 'Flexível') NOT NULL DEFAULT 'Integral',
    dataInicio DATE NOT NULL,
    dataDesligamento DATE NULL,
    email VARCHAR(190) NULL,
    telefone VARCHAR(20) NULL,
    cep CHAR(8) NULL,
    logradouro VARCHAR(150) NULL,
    numero VARCHAR(20) NULL,
    complemento VARCHAR(100) NULL,
    bairro VARCHAR(100) NULL,
    cidade VARCHAR(100) NULL,
    uf CHAR(2) NULL,
    idUsuario INT UNSIGNED NULL,
    observacoes VARCHAR(500) NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idColaborador),
    UNIQUE KEY uq_tbColaborador_cpf (cpf),
    UNIQUE KEY uq_tbColaborador_idUsuario (idUsuario),
    KEY idx_tbColaborador_tipo_ativo (tipoVinculo, ativo),
    KEY idx_tbColaborador_nomeCompleto (nomeCompleto),
    KEY idx_tbColaborador_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbColaborador_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbColaborador_usuario
        FOREIGN KEY (idUsuario) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbColaborador_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbColaborador_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbRegistroPlantao (
    idRegistroPlantao INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tipoRegistro ENUM('Passagem de Turno', 'Ocorrência', 'Aviso Geral') NOT NULL DEFAULT 'Passagem de Turno',
    prioridade ENUM('Normal', 'Atenção', 'Urgente') NOT NULL DEFAULT 'Normal',
    statusRegistro ENUM('Aberto', 'Em acompanhamento', 'Resolvido') NOT NULL DEFAULT 'Aberto',
    fixado TINYINT(1) NOT NULL DEFAULT 0,
    dataOcorrencia DATE NOT NULL,
    turno ENUM('Manhã', 'Tarde', 'Noite', 'Integral') NOT NULL DEFAULT 'Manhã',
    titulo VARCHAR(150) NOT NULL,
    descricao TEXT NOT NULL,
    idColaborador INT UNSIGNED NULL,
    idAcolhido INT UNSIGNED NULL,
    observacaoResolucao VARCHAR(500) NULL,
    resolvidoPor INT UNSIGNED NULL,
    resolvidoEm DATETIME NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idRegistroPlantao),
    KEY idx_tbRegistroPlantao_data_turno (dataOcorrencia, turno),
    KEY idx_tbRegistroPlantao_status_prioridade (statusRegistro, prioridade),
    KEY idx_tbRegistroPlantao_fixado (fixado),
    KEY idx_tbRegistroPlantao_idColaborador (idColaborador),
    KEY idx_tbRegistroPlantao_idAcolhido (idAcolhido),
    KEY idx_tbRegistroPlantao_resolvidoPor (resolvidoPor),
    KEY idx_tbRegistroPlantao_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbRegistroPlantao_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbRegistroPlantao_colaborador
        FOREIGN KEY (idColaborador) REFERENCES tbColaborador (idColaborador)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbRegistroPlantao_acolhido
        FOREIGN KEY (idAcolhido) REFERENCES tbAcolhido (idAcolhido)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbRegistroPlantao_resolvidoPor
        FOREIGN KEY (resolvidoPor) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbRegistroPlantao_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbRegistroPlantao_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbEscalaPlantao (
    idEscala INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idColaborador INT UNSIGNED NOT NULL,
    dataPlantao DATE NOT NULL,
    turno ENUM('Manhã', 'Tarde', 'Noite', 'Integral') NOT NULL DEFAULT 'Manhã',
    statusEscala ENUM('Confirmado', 'Troca', 'Folga', 'Falta', 'Férias') NOT NULL DEFAULT 'Confirmado',
    horaInicio TIME NULL,
    horaFim TIME NULL,
    observacoes VARCHAR(255) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idEscala),
    UNIQUE KEY uq_tbEscalaPlantao_colab_data_turno (idColaborador, dataPlantao, turno),
    KEY idx_tbEscalaPlantao_data_turno (dataPlantao, turno),
    KEY idx_tbEscalaPlantao_status (statusEscala),
    KEY idx_tbEscalaPlantao_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbEscalaPlantao_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbEscalaPlantao_colaborador
        FOREIGN KEY (idColaborador) REFERENCES tbColaborador (idColaborador)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbEscalaPlantao_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbEscalaPlantao_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbAgendaEvento (
    idEvento INT UNSIGNED NOT NULL AUTO_INCREMENT,
    titulo VARCHAR(150) NOT NULL,
    categoria ENUM('Reunião', 'Vistoria / Órgão Público', 'Audiência / Judicial', 'Treinamento', 'Evento / Comemorativo', 'Manutenção', 'Outro') NOT NULL DEFAULT 'Reunião',
    statusEvento ENUM('Agendado', 'Confirmado', 'Concluído', 'Cancelado') NOT NULL DEFAULT 'Agendado',
    dataEvento DATE NOT NULL,
    diaInteiro TINYINT(1) NOT NULL DEFAULT 0,
    horaInicio TIME NULL,
    horaFim TIME NULL,
    localEvento VARCHAR(150) NULL,
    descricao TEXT NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idEvento),
    KEY idx_tbAgendaEvento_data_status (dataEvento, statusEvento),
    KEY idx_tbAgendaEvento_categoria (categoria),
    KEY idx_tbAgendaEvento_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbAgendaEvento_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbAgendaEvento_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbAgendaEvento_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbAgendaEventoParticipante (
    idEvento INT UNSIGNED NOT NULL,
    idColaborador INT UNSIGNED NOT NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (idEvento, idColaborador),
    KEY idx_tbAgendaEventoParticipante_colaborador (idColaborador),
    CONSTRAINT fk_tbAgendaEventoParticipante_evento
        FOREIGN KEY (idEvento) REFERENCES tbAgendaEvento (idEvento)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_tbAgendaEventoParticipante_colaborador
        FOREIGN KEY (idColaborador) REFERENCES tbColaborador (idColaborador)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbDocumentoInstitucional (
    idDocumento INT UNSIGNED NOT NULL AUTO_INCREMENT,
    titulo VARCHAR(150) NOT NULL,
    categoria ENUM('Alvará Sanitário', 'AVCB / Bombeiros', 'CMAS / CMDCA', 'Certidão Negativa (CND)', 'Estatuto / Regimento', 'Ata da Diretoria', 'Convênio / Parceria', 'Licença / Outros') NOT NULL DEFAULT 'Certidão Negativa (CND)',
    numeroDocumento VARCHAR(80) NULL,
    orgaoEmissor VARCHAR(120) NULL,
    dataEmissao DATE NULL,
    dataValidade DATE NULL,
    semValidade TINYINT(1) NOT NULL DEFAULT 0,
    diasAlertaAntes SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    caminhoArquivo VARCHAR(255) NULL,
    nomeOriginalArquivo VARCHAR(255) NULL,
    observacoes VARCHAR(500) NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idDocumento),
    KEY idx_tbDocumentoInstitucional_validade_ativo (ativo, semValidade, dataValidade),
    KEY idx_tbDocumentoInstitucional_categoria (categoria),
    KEY idx_tbDocumentoInstitucional_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbDocumentoInstitucional_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbDocumentoInstitucional_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbDocumentoInstitucional_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbConfiguracaoAuditoria (
    idConfiguracao TINYINT UNSIGNED NOT NULL,
    gravarArquivoLog TINYINT(1) NOT NULL DEFAULT 1,
    retencaoDias SMALLINT UNSIGNED NULL DEFAULT NULL,
    ultimaLimpezaEm DATETIME NULL DEFAULT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL DEFAULT NULL,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idConfiguracao),
    CONSTRAINT fk_tbConfiguracaoAuditoria_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tbConfiguracaoAuditoria (idConfiguracao, gravarArquivoLog, retencaoDias)
VALUES (1, 1, NULL);

CREATE TABLE IF NOT EXISTS tbDocumentoAcolhido (
    idDocumentoAcolhido INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAcolhido INT UNSIGNED NOT NULL,
    tipoDocumento ENUM(
        'RG / Identidade',
        'CPF',
        'Certidão de Nascimento',
        'Cartão SUS',
        'Guia de Acolhimento',
        'Ofício / Decisão Judicial',
        'Laudo / Receita Médica',
        'Histórico Escolar',
        'Outros'
    ) NOT NULL DEFAULT 'Outros',
    titulo VARCHAR(150) NOT NULL,
    numeroDocumento VARCHAR(80) NULL,
    dataDocumento DATE NULL,
    caminhoArquivo VARCHAR(255) NOT NULL,
    nomeOriginalArquivo VARCHAR(255) NOT NULL,
    observacoes VARCHAR(500) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (idDocumentoAcolhido),
    KEY idx_tbDocumentoAcolhido_acolhido_data (idAcolhido, criadoEm),
    KEY idx_tbDocumentoAcolhido_tipo (tipoDocumento),
    KEY idx_tbDocumentoAcolhido_idUsuarioCriacao (idUsuarioCriacao),
    CONSTRAINT fk_tbDocumentoAcolhido_acolhido
        FOREIGN KEY (idAcolhido) REFERENCES tbAcolhido (idAcolhido)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbDocumentoAcolhido_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbVisitanteAutorizacao (
    idAutorizacao INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAcolhido INT UNSIGNED NOT NULL,
    nomeVisitante VARCHAR(150) NOT NULL,
    documento VARCHAR(30) NULL,
    parentescoVinculo VARCHAR(80) NOT NULL,
    telefone VARCHAR(30) NULL,
    tipoPermissao ENUM('Autorizado', 'Restrito / Proibido') NOT NULL DEFAULT 'Autorizado',
    motivoObservacao VARCHAR(500) NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idAutorizacao),
    KEY idx_tbVisitanteAutorizacao_acolhido_tipo (idAcolhido, tipoPermissao, ativo),
    KEY idx_tbVisitanteAutorizacao_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbVisitanteAutorizacao_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbVisitanteAutorizacao_acolhido
        FOREIGN KEY (idAcolhido) REFERENCES tbAcolhido (idAcolhido)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbVisitanteAutorizacao_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbVisitanteAutorizacao_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbVisitaAcolhido (
    idVisita INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAcolhimento INT UNSIGNED NOT NULL,
    idAcolhido INT UNSIGNED NOT NULL,
    nomeVisitante VARCHAR(150) NOT NULL,
    documentoVisitante VARCHAR(30) NULL,
    parentescoVinculo VARCHAR(80) NOT NULL,
    telefoneVisitante VARCHAR(30) NULL,
    dataHoraEntrada DATETIME NOT NULL,
    dataHoraSaida DATETIME NULL,
    situacaoVisita ENUM('Em andamento', 'Encerrada', 'Bloqueada / Recusada') NOT NULL DEFAULT 'Em andamento',
    observacoes VARCHAR(500) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idVisita),
    KEY idx_tbVisitaAcolhido_entrada_situacao (dataHoraEntrada, situacaoVisita),
    KEY idx_tbVisitaAcolhido_acolhido (idAcolhido, dataHoraEntrada),
    KEY idx_tbVisitaAcolhido_acolhimento (idAcolhimento),
    KEY idx_tbVisitaAcolhido_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbVisitaAcolhido_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbVisitaAcolhido_acolhimento
        FOREIGN KEY (idAcolhimento) REFERENCES tbAcolhimento (idAcolhimento)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbVisitaAcolhido_acolhido
        FOREIGN KEY (idAcolhido) REFERENCES tbAcolhido (idAcolhido)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbVisitaAcolhido_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbVisitaAcolhido_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbSaidaTemporaria (
    idSaidaTemporaria INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAcolhimento INT UNSIGNED NOT NULL,
    idAcolhido INT UNSIGNED NOT NULL,
    motivoSaida ENUM(
        'Escola / Curso',
        'Trabalho',
        'Consulta / Exame Médico',
        'Audiência / Compromisso Legal',
        'Passeio / Visita Familiar',
        'Atividade Externa',
        'Evasão / Fuga',
        'Outro'
    ) NOT NULL DEFAULT 'Atividade Externa',
    destino VARCHAR(200) NOT NULL,
    acompanhanteResponsavel VARCHAR(150) NULL,
    telefoneContato VARCHAR(30) NULL,
    dataHoraSaida DATETIME NOT NULL,
    previsaoRetorno DATETIME NULL,
    dataHoraRetorno DATETIME NULL,
    statusSaida ENUM('Fora da casa', 'Retornou', 'Evasão', 'Cancelada') NOT NULL DEFAULT 'Fora da casa',
    observacoes VARCHAR(500) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idSaidaTemporaria),
    KEY idx_tbSaidaTemporaria_status_saida (statusSaida, dataHoraSaida),
    KEY idx_tbSaidaTemporaria_acolhido (idAcolhido, dataHoraSaida),
    KEY idx_tbSaidaTemporaria_acolhimento (idAcolhimento),
    KEY idx_tbSaidaTemporaria_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbSaidaTemporaria_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbSaidaTemporaria_acolhimento
        FOREIGN KEY (idAcolhimento) REFERENCES tbAcolhimento (idAcolhimento)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbSaidaTemporaria_acolhido
        FOREIGN KEY (idAcolhido) REFERENCES tbAcolhido (idAcolhido)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbSaidaTemporaria_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbSaidaTemporaria_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbCategoriaEstoque (
    idCategoriaEstoque INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomeCategoria VARCHAR(120) NOT NULL,
    descricaoCategoria VARCHAR(500) NULL,
    tipoCategoria ENUM(
        'Insumo Geral',
        'Medicamento',
        'Alimento',
        'Higiene / Limpeza',
        'Vestuário / Enxoval',
        'Material de Enfermagem'
    ) NOT NULL DEFAULT 'Insumo Geral',
    controlaValidade TINYINT(1) NOT NULL DEFAULT 0,
    itemControlado TINYINT(1) NOT NULL DEFAULT 0,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idCategoriaEstoque),
    UNIQUE KEY uk_tbCategoriaEstoque_nome (nomeCategoria),
    KEY idx_tbCategoriaEstoque_ativo (ativo),
    KEY idx_tbCategoriaEstoque_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbCategoriaEstoque_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbCategoriaEstoque_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbCategoriaEstoque_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbLocalEstoque (
    idLocalEstoque INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomeLocal VARCHAR(120) NOT NULL,
    tipoLocal ENUM(
        'Despensa / Cozinha',
        'Farmácia / Enfermaria',
        'Almoxarifado Geral',
        'Higiene / Limpeza',
        'Rouparia / Enxoval',
        'Geladeira / Câmara Fria',
        'Outro'
    ) NOT NULL DEFAULT 'Almoxarifado Geral',
    descricaoLocal VARCHAR(500) NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idLocalEstoque),
    UNIQUE KEY uk_tbLocalEstoque_nome (nomeLocal),
    KEY idx_tbLocalEstoque_ativo (ativo),
    KEY idx_tbLocalEstoque_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbLocalEstoque_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbLocalEstoque_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLocalEstoque_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbItemEstoque (
    idItemEstoque INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idCategoriaEstoque INT UNSIGNED NOT NULL,
    idLocalPadrao INT UNSIGNED NULL,
    codigoBarras VARCHAR(60) NULL,
    nomeItem VARCHAR(160) NOT NULL,
    marcaLaboratorio VARCHAR(120) NULL,
    descricaoPrincipioAtivo VARCHAR(500) NULL,
    unidadeMedida VARCHAR(30) NOT NULL DEFAULT 'un',
    unidadeEmbalagem VARCHAR(30) NULL,
    fatorConversao DECIMAL(12,3) NOT NULL DEFAULT 1.000,
    quantidadeMinima DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    quantidadeAtual DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    controlaValidade TINYINT(1) NOT NULL DEFAULT 0,
    itemControlado TINYINT(1) NOT NULL DEFAULT 0,
    dosagemConcentracao VARCHAR(80) NULL,
    formaFarmaceutica VARCHAR(60) NULL,
    viaAdministracao VARCHAR(60) NULL,
    exigeReceita ENUM('Não exige', 'Receita Simples', 'Receita Especial / Controlado') NOT NULL DEFAULT 'Não exige',
    conservacao VARCHAR(80) NULL,
    tamanhoEspecificacao VARCHAR(80) NULL,
    observacoes VARCHAR(500) NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idItemEstoque),
    UNIQUE KEY uk_tbItemEstoque_codigoBarras (codigoBarras),
    KEY idx_tbItemEstoque_categoria (idCategoriaEstoque, ativo),
    KEY idx_tbItemEstoque_local (idLocalPadrao),
    KEY idx_tbItemEstoque_nome (nomeItem),
    KEY idx_tbItemEstoque_estoque_minimo (ativo, quantidadeAtual, quantidadeMinima),
    KEY idx_tbItemEstoque_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbItemEstoque_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbItemEstoque_categoria
        FOREIGN KEY (idCategoriaEstoque) REFERENCES tbCategoriaEstoque (idCategoriaEstoque)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbItemEstoque_localPadrao
        FOREIGN KEY (idLocalPadrao) REFERENCES tbLocalEstoque (idLocalEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbItemEstoque_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbItemEstoque_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbLoteEstoque (
    idLoteEstoque INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idItemEstoque INT UNSIGNED NOT NULL,
    idLocalEstoque INT UNSIGNED NULL,
    numeroLote VARCHAR(60) NOT NULL,
    dataFabricacao DATE NULL,
    dataValidade DATE NULL,
    quantidadeAtual DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    observacoes VARCHAR(255) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idLoteEstoque),
    KEY idx_tbLoteEstoque_fefo (idItemEstoque, quantidadeAtual, dataValidade),
    KEY idx_tbLoteEstoque_item_lote (idItemEstoque, numeroLote, dataValidade),
    KEY idx_tbLoteEstoque_validade (dataValidade, quantidadeAtual),
    KEY idx_tbLoteEstoque_local (idLocalEstoque),
    KEY idx_tbLoteEstoque_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbLoteEstoque_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbLoteEstoque_item
        FOREIGN KEY (idItemEstoque) REFERENCES tbItemEstoque (idItemEstoque)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLoteEstoque_local
        FOREIGN KEY (idLocalEstoque) REFERENCES tbLocalEstoque (idLocalEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbLoteEstoque_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbLoteEstoque_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbMovimentacaoEstoque (
    idMovimentacaoEstoque INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tipoMovimentacao ENUM('Entrada', 'Saída', 'Ajuste') NOT NULL,
    subtipoMovimentacao ENUM(
        'Doação',
        'Compra',
        'Devolução',
        'Transferência',
        'Consumo Interno',
        'Dispensação / Acolhido',
        'Perda / Avaria',
        'Vencimento / Descarte',
        'Inventário / Balanço',
        'Outro'
    ) NOT NULL,
    dataMovimentacao DATETIME NOT NULL,
    numeroDocumento VARCHAR(60) NULL,
    origemDestino VARCHAR(160) NULL,
    idFornecedorPrestador INT UNSIGNED NULL,
    idDoadorContribuinte INT UNSIGNED NULL,
    idAcolhido INT UNSIGNED NULL,
    idColaboradorResponsavel INT UNSIGNED NULL,
    idLocalEstoque INT UNSIGNED NULL,
    observacoes VARCHAR(500) NULL,
    statusMovimentacao ENUM('Concluída', 'Cancelada') NOT NULL DEFAULT 'Concluída',
    motivoCancelamento VARCHAR(255) NULL,
    canceladoPor INT UNSIGNED NULL,
    canceladoEm DATETIME NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idMovimentacaoEstoque),
    KEY idx_tbMovimentacaoEstoque_tipo_data (tipoMovimentacao, dataMovimentacao),
    KEY idx_tbMovimentacaoEstoque_status (statusMovimentacao, dataMovimentacao),
    KEY idx_tbMovimentacaoEstoque_fornecedor (idFornecedorPrestador),
    KEY idx_tbMovimentacaoEstoque_doador (idDoadorContribuinte),
    KEY idx_tbMovimentacaoEstoque_acolhido (idAcolhido),
    KEY idx_tbMovimentacaoEstoque_colaborador (idColaboradorResponsavel),
    KEY idx_tbMovimentacaoEstoque_local (idLocalEstoque),
    KEY idx_tbMovimentacaoEstoque_canceladoPor (canceladoPor),
    KEY idx_tbMovimentacaoEstoque_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbMovimentacaoEstoque_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbMovimentacaoEstoque_fornecedor
        FOREIGN KEY (idFornecedorPrestador) REFERENCES tbFornecedorPrestador (idFornecedorPrestador)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbMovimentacaoEstoque_doador
        FOREIGN KEY (idDoadorContribuinte) REFERENCES tbDoadorContribuinte (idDoadorContribuinte)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbMovimentacaoEstoque_acolhido
        FOREIGN KEY (idAcolhido) REFERENCES tbAcolhido (idAcolhido)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbMovimentacaoEstoque_colaborador
        FOREIGN KEY (idColaboradorResponsavel) REFERENCES tbColaborador (idColaborador)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbMovimentacaoEstoque_local
        FOREIGN KEY (idLocalEstoque) REFERENCES tbLocalEstoque (idLocalEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbMovimentacaoEstoque_canceladoPor
        FOREIGN KEY (canceladoPor) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbMovimentacaoEstoque_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbMovimentacaoEstoque_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbMovimentacaoEstoqueItem (
    idMovimentacaoItem INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idMovimentacaoEstoque INT UNSIGNED NOT NULL,
    idItemEstoque INT UNSIGNED NOT NULL,
    idLoteEstoque INT UNSIGNED NULL,
    unidadeInformada VARCHAR(30) NOT NULL,
    fatorAplicado DECIMAL(12,3) NOT NULL DEFAULT 1.000,
    quantidadeInformada DECIMAL(12,3) NOT NULL,
    quantidadeBase DECIMAL(12,3) NOT NULL,
    direcaoAjuste ENUM('Entrada', 'Saída') NOT NULL DEFAULT 'Entrada',
    valorUnitario DECIMAL(12,2) NULL,
    saldoAnterior DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    saldoPosterior DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    observacaoItem VARCHAR(255) NULL,
    PRIMARY KEY (idMovimentacaoItem),
    KEY idx_tbMovimentacaoEstoqueItem_mov (idMovimentacaoEstoque),
    KEY idx_tbMovimentacaoEstoqueItem_item (idItemEstoque),
    KEY idx_tbMovimentacaoEstoqueItem_lote (idLoteEstoque),
    CONSTRAINT fk_tbMovimentacaoEstoqueItem_mov
        FOREIGN KEY (idMovimentacaoEstoque) REFERENCES tbMovimentacaoEstoque (idMovimentacaoEstoque)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_tbMovimentacaoEstoqueItem_item
        FOREIGN KEY (idItemEstoque) REFERENCES tbItemEstoque (idItemEstoque)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbMovimentacaoEstoqueItem_lote
        FOREIGN KEY (idLoteEstoque) REFERENCES tbLoteEstoque (idLoteEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbInventarioEstoque (
    idInventarioEstoque INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tituloInventario VARCHAR(150) NOT NULL,
    idLocalEstoque INT UNSIGNED NULL,
    idCategoriaEstoque INT UNSIGNED NULL,
    dataInventario DATETIME NOT NULL,
    totalItensContados INT UNSIGNED NOT NULL DEFAULT 0,
    totalDivergencias INT UNSIGNED NOT NULL DEFAULT 0,
    idMovimentacaoAjuste INT UNSIGNED NULL,
    observacoes VARCHAR(500) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idInventarioEstoque),
    KEY idx_tbInventarioEstoque_data (dataInventario),
    KEY idx_tbInventarioEstoque_local (idLocalEstoque),
    KEY idx_tbInventarioEstoque_categoria (idCategoriaEstoque),
    KEY idx_tbInventarioEstoque_movAjuste (idMovimentacaoAjuste),
    KEY idx_tbInventarioEstoque_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbInventarioEstoque_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbInventarioEstoque_local
        FOREIGN KEY (idLocalEstoque) REFERENCES tbLocalEstoque (idLocalEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbInventarioEstoque_categoria
        FOREIGN KEY (idCategoriaEstoque) REFERENCES tbCategoriaEstoque (idCategoriaEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbInventarioEstoque_movAjuste
        FOREIGN KEY (idMovimentacaoAjuste) REFERENCES tbMovimentacaoEstoque (idMovimentacaoEstoque)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_tbInventarioEstoque_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbInventarioEstoque_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbInventarioEstoqueItem (
    idInventarioItem INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idInventarioEstoque INT UNSIGNED NOT NULL,
    idItemEstoque INT UNSIGNED NOT NULL,
    saldoSistema DECIMAL(12,3) NOT NULL,
    saldoContado DECIMAL(12,3) NOT NULL,
    diferenca DECIMAL(12,3) NOT NULL,
    observacaoItem VARCHAR(255) NULL,
    PRIMARY KEY (idInventarioItem),
    KEY idx_tbInventarioEstoqueItem_inv (idInventarioEstoque),
    KEY idx_tbInventarioEstoqueItem_item (idItemEstoque),
    CONSTRAINT fk_tbInventarioEstoqueItem_inv
        FOREIGN KEY (idInventarioEstoque) REFERENCES tbInventarioEstoque (idInventarioEstoque)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_tbInventarioEstoqueItem_item
        FOREIGN KEY (idItemEstoque) REFERENCES tbItemEstoque (idItemEstoque)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbListaReposicao (
    idListaReposicao INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tituloLista VARCHAR(150) NOT NULL,
    modalidade ENUM('Pedido de Compra', 'Campanha de Doação', 'Compra e Doação') NOT NULL DEFAULT 'Pedido de Compra',
    statusLista ENUM('Aberta', 'Em andamento', 'Atendida', 'Cancelada') NOT NULL DEFAULT 'Aberta',
    dataSolicitacao DATETIME NOT NULL,
    observacoes VARCHAR(500) NULL,
    idUsuarioCriacao INT UNSIGNED NOT NULL,
    idUsuarioAlteracao INT UNSIGNED NULL,
    criadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idListaReposicao),
    KEY idx_tbListaReposicao_status_data (statusLista, dataSolicitacao),
    KEY idx_tbListaReposicao_idUsuarioCriacao (idUsuarioCriacao),
    KEY idx_tbListaReposicao_idUsuarioAlteracao (idUsuarioAlteracao),
    CONSTRAINT fk_tbListaReposicao_usuarioCriacao
        FOREIGN KEY (idUsuarioCriacao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_tbListaReposicao_usuarioAlteracao
        FOREIGN KEY (idUsuarioAlteracao) REFERENCES tbUsuario (idUsuario)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbListaReposicaoItem (
    idListaReposicaoItem INT UNSIGNED NOT NULL AUTO_INCREMENT,
    idListaReposicao INT UNSIGNED NOT NULL,
    idItemEstoque INT UNSIGNED NOT NULL,
    saldoNoMomento DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    minimoNoMomento DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    quantidadeSolicitada DECIMAL(12,3) NOT NULL,
    unidadeSolicitada VARCHAR(30) NOT NULL,
    prioridade ENUM('Urgente', 'Normal') NOT NULL DEFAULT 'Normal',
    PRIMARY KEY (idListaReposicaoItem),
    KEY idx_tbListaReposicaoItem_lista (idListaReposicao),
    KEY idx_tbListaReposicaoItem_item (idItemEstoque),
    CONSTRAINT fk_tbListaReposicaoItem_lista
        FOREIGN KEY (idListaReposicao) REFERENCES tbListaReposicao (idListaReposicao)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_tbListaReposicaoItem_item
        FOREIGN KEY (idItemEstoque) REFERENCES tbItemEstoque (idItemEstoque)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbSchemaMigration (
    arquivo VARCHAR(255) NOT NULL,
    aplicadaEm TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (arquivo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;