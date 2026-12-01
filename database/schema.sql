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