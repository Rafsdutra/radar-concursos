<?php

declare(strict_types=1);

return [
    'admin' => [
        'name' => env('ADMIN_NAME', 'Admin'),
        'email' => env('ADMIN_EMAIL', 'admin@radar.local'),
        'password' => env('ADMIN_PASSWORD', ''),
    ],

    // Permite que novos usuários se cadastrem sozinhos (desligue em produção se for uso pessoal).
    'registration_enabled' => (bool) env('REGISTRATION_ENABLED', true),

    'scraper' => [
        'user_agent' => env('SCRAPER_USER_AGENT', 'RadarConcursosBot/1.0'),
        'contact' => env('SCRAPER_CONTACT'),
        'min_delay_ms' => (int) env('SCRAPER_MIN_DELAY_MS', 3000),
        'max_delay_ms' => (int) env('SCRAPER_MAX_DELAY_MS', 5000),
        'timeout' => (int) env('SCRAPER_TIMEOUT', 30),
        'retries' => (int) env('SCRAPER_RETRIES', 3),
        'raw_disk' => env('SCRAPER_RAW_DISK', 'local'),
    ],

    // INLabs (Imprensa Nacional): download gratuito do DOU em XML, com conta própria.
    'inlabs' => [
        'email' => env('INLABS_EMAIL'),
        'password' => env('INLABS_PASSWORD'),
    ],

    'health' => [
        // Sem sucesso há mais de N horas → alerta ao admin
        'max_hours_without_success' => (int) env('SOURCE_MAX_HOURS_WITHOUT_SUCCESS', 24),
    ],

    'documents' => [
        // Baixar e ler editais/retificações (PDF) citados pelas fontes.
        'enabled' => (bool) env('DOCUMENTS_PROCESSING_ENABLED', true),
    ],

    'llm' => [
        // Extração estruturada via LLM para as lacunas da leitura por regras (desligada por padrão).
        // Vai em lote (Message Batches, metade do preço): llm:submit envia, llm:collect busca o resultado.
        'enabled' => (bool) env('LLM_EXTRACTION_ENABLED', false),
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('LLM_MODEL', 'claude-opus-5-5'),
        // Documentos enviados por dia (lote + chamadas na hora).
        'daily_limit' => (int) env('LLM_DAILY_LIMIT', 50),
        'batch_size' => (int) env('LLM_BATCH_SIZE', 20),
        'max_input_chars' => (int) env('LLM_MAX_INPUT_CHARS', 200000),
        // PDF original vai quando não há texto (escaneado) ou o quadro de cargos não foi lido; acima disso, vai o texto.
        'pdf_max_bytes' => (int) env('LLM_PDF_MAX_BYTES', 20 * 1024 * 1024),
        'timeout' => (int) env('LLM_TIMEOUT', 120),
        // Verificação dos nomes de cargo que as regras não confirmam (cargos:review-names): chamada curta
        // por concurso, só nomes. Mesmo modelo dos editais, a menos que LLM_CARGO_MODEL diga outro.
        'cargo_model' => env('LLM_CARGO_MODEL', env('LLM_MODEL', 'claude-opus-5-5')),
        'cargo_daily_limit' => (int) env('LLM_CARGO_DAILY_LIMIT', 100),
    ],

    'notifications' => [
        'digest_time' => env('DIGEST_TIME', '07:00'),
        'timezone' => 'America/Sao_Paulo',
        // Eventos mais velhos que isso (ex.: reprocessamento) são marcados sem alertar.
        'max_event_age_hours' => (int) env('ALERTS_MAX_EVENT_AGE_HOURS', 48),
    ],

    // Testes E2E (banco radar_e2e): credencial só de teste, usada pelo E2eSeeder.
    'e2e' => [
        'password' => env('E2E_PASSWORD', 'e2e-senha-de-teste'),
    ],

    // Monitoramento externo: URL de ping (ex.: Healthchecks.io) chamada a cada rodada do agendador.
    // Se o scheduler ou o Horizon pararem, o serviço avisa por e-mail.
    'monitoring' => [
        'heartbeat_url' => env('HEALTHCHECK_PING_URL'),
    ],
];
