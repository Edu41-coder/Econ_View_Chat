-- Econ View - chat con Claude sobre un conjunto de datos.
-- Se puede ejecutar más de una vez. Requiere 008_chat.sql.
--
-- Una conversación con dataset_id está ligada a la versión exacta del conjunto que se usó al crearla.
-- Solo pueden usarla el propietario del conjunto y los miembros de su proyecto.
-- Al borrar el conjunto para siempre, se borran también sus conversaciones.

SET NAMES utf8mb4;

ALTER TABLE chat_conversations
    ADD COLUMN IF NOT EXISTS dataset_id BIGINT UNSIGNED NULL AFTER user_id,
    ADD COLUMN IF NOT EXISTS version_id BIGINT UNSIGNED NULL AFTER dataset_id,
    ADD INDEX IF NOT EXISTS idx_chat_conversations_dataset (user_id, dataset_id, deleted_at, updated_at);

ALTER TABLE chat_conversations
    ADD CONSTRAINT fk_chat_conversations_dataset FOREIGN KEY IF NOT EXISTS (dataset_id)
        REFERENCES datasets (id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_chat_conversations_version FOREIGN KEY IF NOT EXISTS (version_id)
        REFERENCES dataset_versions (id) ON DELETE CASCADE;

-- Gráfico que el usuario adjuntó a su pregunta. Si se borra el gráfico, la pregunta se queda sin imagen.
ALTER TABLE chat_messages
    ADD COLUMN IF NOT EXISTS visualization_id BIGINT UNSIGNED NULL AFTER role;

ALTER TABLE chat_messages
    ADD CONSTRAINT fk_chat_messages_visualization FOREIGN KEY IF NOT EXISTS (visualization_id)
        REFERENCES visualizations (id) ON DELETE SET NULL;
