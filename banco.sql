SELECT 'CREATE DATABASE marketauto ENCODING ''UTF8'' TEMPLATE template0'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'marketauto')\gexec

\connect marketauto

BEGIN;

CREATE TABLE IF NOT EXISTS clientes (
    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    cpf VARCHAR(14) NOT NULL UNIQUE,
    email VARCHAR(160) NOT NULL UNIQUE,
    senha_hash VARCHAR(255) NOT NULL,
    criado_em TIMESTAMP NOT NULL
);

CREATE TABLE IF NOT EXISTS produtos (
    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    codigo VARCHAR(40) NOT NULL UNIQUE,
    nome VARCHAR(120) NOT NULL,
    preco_centavos INTEGER NOT NULL CHECK (preco_centavos >= 0),
    peso_g INTEGER NOT NULL DEFAULT 0 CHECK (peso_g >= 0),
    qtd INTEGER NOT NULL DEFAULT 0 CHECK (qtd >= 0),
    monitorado BOOLEAN NOT NULL DEFAULT FALSE,
    ativo BOOLEAN NOT NULL DEFAULT TRUE
);

DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_name = 'produtos' AND column_name = 'prateleira'
    ) THEN
        ALTER TABLE produtos RENAME COLUMN prateleira TO qtd;
        ALTER TABLE produtos ALTER COLUMN qtd TYPE INTEGER;
        ALTER TABLE produtos ALTER COLUMN qtd SET DEFAULT 0;
        UPDATE produtos SET qtd = 10;
    END IF;
END $$;

ALTER TABLE produtos
    ADD COLUMN IF NOT EXISTS monitorado BOOLEAN NOT NULL DEFAULT FALSE;

CREATE INDEX IF NOT EXISTS idx_produtos_nome ON produtos (LOWER(nome));

CREATE TABLE IF NOT EXISTS amostras (
    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    produto_id INTEGER NOT NULL,
    peso_g NUMERIC(9,2) NOT NULL CHECK (peso_g > 0),
    criada_em TIMESTAMP NOT NULL,
    CONSTRAINT fk_amostra_produto FOREIGN KEY (produto_id) REFERENCES produtos (id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_amostras_produto ON amostras (produto_id);

CREATE TABLE IF NOT EXISTS balanca (
    id SMALLINT PRIMARY KEY DEFAULT 1 CHECK (id = 1),
    fator NUMERIC(14,6) NULL,
    zero_bruto BIGINT NULL,
    desconhecidos JSONB NOT NULL DEFAULT '[]',
    atualizado_em TIMESTAMP NOT NULL
);

CREATE TABLE IF NOT EXISTS tokens_porta (
    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    token CHAR(32) NOT NULL UNIQUE,
    criado_em TIMESTAMP NOT NULL,
    expira_em TIMESTAMP NOT NULL,
    usado_em TIMESTAMP NULL,
    cliente_id INTEGER NULL,
    resultado VARCHAR(20) NULL CHECK (resultado IN ('entrada', 'saida', 'negado')),
    CONSTRAINT fk_token_cliente FOREIGN KEY (cliente_id) REFERENCES clientes (id)
);

ALTER TABLE tokens_porta
    ADD COLUMN IF NOT EXISTS resultado VARCHAR(20) NULL CHECK (resultado IN ('entrada', 'saida', 'negado'));

CREATE TABLE IF NOT EXISTS sessoes_compra (
    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    cliente_id INTEGER NOT NULL,
    situacao VARCHAR(24) NOT NULL
        CHECK (situacao IN ('aberta', 'aguardando_pagamento', 'paga')),
    total_centavos INTEGER NOT NULL DEFAULT 0 CHECK (total_centavos >= 0),
    metodo_pagamento VARCHAR(20) NULL CHECK (metodo_pagamento IN ('pix', 'cartao')),
    aberta_em TIMESTAMP NOT NULL,
    encerrada_em TIMESTAMP NULL,
    paga_em TIMESTAMP NULL,
    saida_liberada_em TIMESTAMP NULL,
    entrada_confirmada_em TIMESTAMP NULL,
    saida_autorizada_em TIMESTAMP NULL,
    CONSTRAINT fk_sessao_cliente FOREIGN KEY (cliente_id) REFERENCES clientes (id)
);

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_name = 'sessoes_compra' AND column_name = 'entrada_confirmada_em'
    ) THEN
        ALTER TABLE sessoes_compra ADD COLUMN entrada_confirmada_em TIMESTAMP NULL;
        UPDATE sessoes_compra SET entrada_confirmada_em = aberta_em;
    END IF;
END $$;

ALTER TABLE sessoes_compra
    ADD COLUMN IF NOT EXISTS saida_autorizada_em TIMESTAMP NULL;

CREATE INDEX IF NOT EXISTS idx_sessoes_cliente_situacao
    ON sessoes_compra (cliente_id, situacao);

CREATE UNIQUE INDEX IF NOT EXISTS unica_sessao_ativa_por_cliente
    ON sessoes_compra (cliente_id)
    WHERE situacao IN ('aberta', 'aguardando_pagamento');

CREATE UNIQUE INDEX IF NOT EXISTS unica_visita_por_cliente
    ON sessoes_compra (cliente_id)
    WHERE saida_liberada_em IS NULL;

CREATE TABLE IF NOT EXISTS itens_sessao (
    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    sessao_id INTEGER NOT NULL,
    produto_id INTEGER NOT NULL,
    quantidade INTEGER NOT NULL DEFAULT 1 CHECK (quantidade > 0),
    preco_unitario_centavos INTEGER NOT NULL CHECK (preco_unitario_centavos >= 0),
    CONSTRAINT fk_item_sessao FOREIGN KEY (sessao_id) REFERENCES sessoes_compra (id),
    CONSTRAINT fk_item_produto FOREIGN KEY (produto_id) REFERENCES produtos (id),
    CONSTRAINT unico_produto_por_sessao UNIQUE (sessao_id, produto_id)
);

CREATE TABLE IF NOT EXISTS eventos (
    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    sessao_id INTEGER NULL,
    tipo VARCHAR(40) NOT NULL,
    dados JSONB NULL,
    criado_em TIMESTAMP NOT NULL,
    CONSTRAINT fk_evento_sessao FOREIGN KEY (sessao_id) REFERENCES sessoes_compra (id)
);

CREATE INDEX IF NOT EXISTS idx_eventos_sessao ON eventos (sessao_id);

CREATE UNIQUE INDEX IF NOT EXISTS unico_evento_dispositivo
    ON eventos ((dados->>'id_evento'))
    WHERE dados ? 'id_evento';

CREATE TABLE IF NOT EXISTS pendencias (
    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    sessao_id INTEGER NOT NULL,
    descricao VARCHAR(255) NOT NULL,
    resolvida BOOLEAN NOT NULL DEFAULT FALSE,
    criada_em TIMESTAMP NOT NULL,
    produto_id INTEGER NULL,
    CONSTRAINT fk_pendencia_sessao FOREIGN KEY (sessao_id) REFERENCES sessoes_compra (id),
    CONSTRAINT fk_pendencia_produto FOREIGN KEY (produto_id) REFERENCES produtos (id)
);

ALTER TABLE pendencias
    ADD COLUMN IF NOT EXISTS produto_id INTEGER NULL REFERENCES produtos (id);

CREATE INDEX IF NOT EXISTS idx_pendencias_abertas
    ON pendencias (sessao_id)
    WHERE NOT resolvida;


COMMIT;
