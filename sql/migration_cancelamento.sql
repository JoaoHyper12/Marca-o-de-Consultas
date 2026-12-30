ALTER TABLE marcacoes
    DROP INDEX uq_profissional_vaga,
    MODIFY COLUMN token_cancelamento VARCHAR(64) NULL,
    ADD COLUMN data_hora_ativa DATETIME GENERATED ALWAYS AS (
        CASE WHEN estado = 'confirmada' THEN data_hora ELSE NULL END
    ) STORED AFTER estado,
    ADD UNIQUE KEY uq_profissional_vaga (profissional_id, data_hora_ativa);

UPDATE marcacoes SET token_cancelamento = NULL WHERE estado = 'cancelada';
