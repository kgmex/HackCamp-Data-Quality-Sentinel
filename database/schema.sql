CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS datasets (
                                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                                        user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    name TEXT NOT NULL,
    original_filename TEXT NOT NULL,
    row_count INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    );

CREATE INDEX IF NOT EXISTS datasets_user_id_idx
    ON datasets(user_id);


CREATE TABLE IF NOT EXISTS dataset_columns (
                                               id INTEGER PRIMARY KEY AUTOINCREMENT,
                                               dataset_id INTEGER NOT NULL REFERENCES datasets(id) ON DELETE CASCADE,
    position INTEGER NOT NULL,
    name TEXT NOT NULL,
    UNIQUE(dataset_id, position)
    );


CREATE TABLE IF NOT EXISTS dataset_rows (
                                            id INTEGER PRIMARY KEY AUTOINCREMENT,
                                            dataset_id INTEGER NOT NULL REFERENCES datasets(id) ON DELETE CASCADE,
    row_number INTEGER NOT NULL,
    row_json TEXT NOT NULL,
    UNIQUE(dataset_id, row_number)
    );

CREATE INDEX IF NOT EXISTS dataset_rows_dataset_id_idx
    ON dataset_rows(dataset_id);


CREATE TABLE IF NOT EXISTS column_profiles (
                                               id INTEGER PRIMARY KEY AUTOINCREMENT,
                                               dataset_id INTEGER NOT NULL REFERENCES datasets(id) ON DELETE CASCADE,
    position INTEGER NOT NULL,
    non_empty_count INTEGER NOT NULL,
    null_count INTEGER NOT NULL,
    distinct_count INTEGER NOT NULL,
    min_value TEXT,
    max_value TEXT,
    inferred_type TEXT NOT NULL,
    UNIQUE(dataset_id, position)
    );

CREATE TABLE IF NOT EXISTS validation_rules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    dataset_id INTEGER NOT NULL REFERENCES datasets(id) ON DELETE CASCADE,
    column_position INTEGER,
    rule_type TEXT NOT NULL,
    config_json TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS validation_rules_dataset_idx ON validation_rules(dataset_id);

CREATE TABLE IF NOT EXISTS validation_runs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    dataset_id INTEGER NOT NULL REFERENCES datasets(id) ON DELETE CASCADE,
    total_rows INTEGER NOT NULL DEFAULT 0,
    passed_rows INTEGER NOT NULL DEFAULT 0,
    failed_rows INTEGER NOT NULL DEFAULT 0,
    quality_score REAL,
    rule_results_json TEXT NOT NULL DEFAULT '[]',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS validation_runs_dataset_idx ON validation_runs(dataset_id, id);

CREATE TABLE IF NOT EXISTS rejected_rows (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    run_id INTEGER NOT NULL REFERENCES validation_runs(id) ON DELETE CASCADE,
    row_number INTEGER NOT NULL,
    row_json TEXT NOT NULL,
    reasons_json TEXT NOT NULL,
    UNIQUE(run_id, row_number)
);

CREATE TABLE IF NOT EXISTS automatic_scan_runs (
    run_id INTEGER PRIMARY KEY REFERENCES validation_runs(id) ON DELETE CASCADE,
    dataset_id INTEGER NOT NULL REFERENCES datasets(id) ON DELETE CASCADE,
    fingerprint TEXT NOT NULL,
    notes_json TEXT NOT NULL DEFAULT '[]'
);
CREATE INDEX IF NOT EXISTS automatic_scan_lookup_idx
    ON automatic_scan_runs(dataset_id, fingerprint, run_id);
