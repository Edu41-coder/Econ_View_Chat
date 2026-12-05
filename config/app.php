<?php

declare(strict_types=1);

use App\Core\Env;

return [
    'name' => Env::get('APP_NAME', 'Econ View'),
    'env' => Env::get('APP_ENV', 'production'),
    'debug' => Env::bool('APP_DEBUG', false),
    'url' => rtrim(Env::get('APP_URL', 'http://localhost'), '/'),
    'key' => Env::get('APP_KEY', ''),
    'locale' => Env::get('APP_LOCALE', 'es'),
    'python_binary' => Env::get('PYTHON_BINARY', 'python'),
    'python_timeout' => Env::int('PYTHON_TIMEOUT', 120),
    'max_upload_mb' => Env::int('MAX_UPLOAD_MB', 25),
    'max_import_rows' => Env::int('MAX_IMPORT_ROWS', 200000),
    'max_import_sheets' => Env::int('MAX_IMPORT_SHEETS', 20),
    // Documentos (PDF, texto, Python, Jupyter) y ZIP.
    'document_max_mb' => Env::int('DOCUMENT_MAX_MB', 20),
    'zip_max_files' => Env::int('ZIP_MAX_FILES', 200),
    'zip_max_mb' => Env::int('ZIP_MAX_MB', 200),
    // Chat con Claude. La clave solo vive en .env y nunca llega al navegador ni a la base de datos.
    'anthropic_api_key' => Env::get('ANTHROPIC_API_KEY', ''),
    'anthropic_model' => Env::get('ANTHROPIC_MODEL', 'claude-opus-5-5'),
    'chat_daily_limit' => Env::int('CHAT_DAILY_LIMIT', 30),
    'chat_max_searches' => Env::int('CHAT_MAX_SEARCHES', 5),
    // Tamaño máximo de la tabla completa que se sube a Claude en el chat de un conjunto.
    'chat_data_max_mb' => Env::int('CHAT_DATA_MAX_MB', 20),
];

