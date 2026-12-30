CREATE TABLE IF NOT EXISTS utilizadores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    perfil ENUM('cliente', 'profissional') NOT NULL DEFAULT 'cliente',
    email_confirmado TINYINT(1) NOT NULL DEFAULT 0,
    token_confirmacao VARCHAR(64) NULL,
    token_confirmacao_expira DATETIME NULL,
    token_reset_pass VARCHAR(64) NULL,
    token_reset_expira DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS horarios_profissional (
    id INT AUTO_INCREMENT PRIMARY KEY,
    profissional_id INT NOT NULL,
    dia_semana TINYINT NOT NULL COMMENT '1=Segunda ... 7=Domingo',
    hora_inicio TIME NOT NULL,
    hora_fim TIME NOT NULL,
    duracao_minutos INT NOT NULL DEFAULT 30,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (profissional_id) REFERENCES utilizadores(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS marcacoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    profissional_id INT NOT NULL,
    cliente_id INT NOT NULL,
    data_hora DATETIME NOT NULL,
    duracao_minutos SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    estado ENUM('confirmada', 'cancelada') NOT NULL DEFAULT 'confirmada',
    data_hora_ativa DATETIME GENERATED ALWAYS AS (
        CASE WHEN estado = 'confirmada' THEN data_hora ELSE NULL END
    ) STORED,
    token_cancelamento VARCHAR(64) NULL UNIQUE,
    token_cancelamento_expira DATETIME NOT NULL,
    lembrete_enviado TINYINT(1) NOT NULL DEFAULT 0,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_profissional_vaga (profissional_id, data_hora_ativa),
    FOREIGN KEY (profissional_id) REFERENCES utilizadores(id) ON DELETE CASCADE,
    FOREIGN KEY (cliente_id) REFERENCES utilizadores(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS tentativas_acesso (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NULL,
    ip VARCHAR(45) NOT NULL,
    acao VARCHAR(40) NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);