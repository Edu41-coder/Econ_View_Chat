-- Econ View - documentos adjuntos a una pregunta del chat de un conjunto.
-- Se puede ejecutar más de una vez. Requiere 009_chat_datasets.sql y 010_documents.sql.
--
-- Solo se guarda qué documentos acompañaban a la pregunta, nunca su contenido. Si el documento se borra para
-- siempre, la pregunta se queda sin él.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS chat_message_documents (
    message_id BIGINT UNSIGNED NOT NULL,
    document_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (message_id, document_id),
    KEY idx_chat_message_documents_document (document_id),
    CONSTRAINT fk_chat_message_documents_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
    CONSTRAINT fk_chat_message_documents_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
