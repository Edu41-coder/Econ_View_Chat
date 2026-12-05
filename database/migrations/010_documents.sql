-- Econ View - documentos: PDF, texto, Markdown, Python y cuadernos de Jupyter.
-- Se puede ejecutar más de una vez. Requiere 002_folders.sql.
--
-- Un documento se guarda tal cual y nunca se ejecuta. Es de su propietario y puede estar en una carpeta suya,
-- en un proyecto, compartido con personas concretas y ligado a un conjunto propio. Quien puede ver ese conjunto
-- también puede leer el documento.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS documents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_id BIGINT UNSIGNED NOT NULL,
    project_id BIGINT UNSIGNED NULL,
    folder_id BIGINT UNSIGNED NULL,
    dataset_id BIGINT UNSIGNED NULL,
    title VARCHAR(250) NOT NULL,
    format_code ENUM('pdf', 'txt', 'md', 'py', 'ipynb') NOT NULL,
    storage_path VARCHAR(1000) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    mime_type VARCHAR(150) NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL,
    checksum_sha256 CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    UNIQUE KEY uq_documents_path (storage_path(255)),
    KEY idx_documents_owner_folder (owner_id, folder_id, deleted_at),
    KEY idx_documents_project (project_id),
    KEY idx_documents_dataset (dataset_id),
    CONSTRAINT fk_documents_owner FOREIGN KEY (owner_id) REFERENCES users(id),
    CONSTRAINT fk_documents_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
    CONSTRAINT fk_documents_folder FOREIGN KEY (folder_id) REFERENCES folders(id),
    -- Al borrar el conjunto para siempre, el documento se queda suelto.
    CONSTRAINT fk_documents_dataset FOREIGN KEY (dataset_id) REFERENCES datasets(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un documento compartido solo se puede leer y descargar.
CREATE TABLE IF NOT EXISTS document_shares (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    shared_with_id BIGINT UNSIGNED NOT NULL,
    shared_by_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at DATETIME NULL,
    UNIQUE KEY uq_document_shares_target (document_id, shared_with_id),
    KEY idx_document_shares_recipient (shared_with_id),
    CONSTRAINT fk_document_shares_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_document_shares_recipient FOREIGN KEY (shared_with_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_document_shares_granter FOREIGN KEY (shared_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
