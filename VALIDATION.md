# Automatic data quality scanning

Copy this patch into the existing project root, merging folders and reviewing overwritten files. It includes the earlier validation implementation so it also works if the single-page patch was skipped. Keep `.git` and `storage/app.sqlite`. The schema creates the required tables without resetting existing data.

After importing a CSV, its dataset page automatically displays the detected issues, check summary, score and flagged rows. No check configuration is needed. Existing datasets are scanned when opened. Results are cached and saved; a new upload triggers a fresh scan when a dataset is next opened so newly available references can be checked. Reports are paginated by 25 flagged records. Previous automatic scans remain accessible under Scan history.

## Inference policy

- Presence: flag blank cells in every column for review, regardless of whether a field is actually required.
- Uniqueness: likely identifier columns only; all copies of duplicates are flagged. Foreign keys may repeat.
- Range: age 0–120; count, quantity, price, cost and amount fields are checked for negative values. Returns/refunds may be valid exceptions.
- Format: named email and URL fields, predominant phone formats and alphanumeric IDs.
- Foreign keys: infer same-named ID columns linked to a likely parent dataset based on the filename and near-unique reference column. A missing or ambiguous reference is not guessed. Upload both customers and orders to test their link.
- Data type: inferred numeric and integer columns, excluding identifiers and phone numbers. Named quantity/count/age fields require integers.
- Length: strongly dominant ID or phone length (at least 95% of populated values).
- Allowed values: common categories in status/country/category/state fields when common values account for at least 95% of observations. Unusual categories are review flags, not confirmed errors.
- Date validity: ISO dates and named date fields, with ambiguous slash date order left unassessed when dominant. A valid future date is not automatically an error.
- Duplicate row: identical complete records.

A type without applicable checks is marked Not assessed, not passed. Blank cells are evaluated by Presence and skipped by other column checks. The quality score measures the percentage of rows without any detected issue, not a guarantee of correctness. Original rows are unchanged. These are heuristic defaults, not business rules. The previous custom-rule implementation is retained at `/datasets/{id}/rules` for the coursework requirement to allow user-defined rules; it is not part of the normal automatic workflow.

## Tests

```sh
php tests/validation.php
php tests/automatic-validation.php /path/to/customers.csv /path/to/orders.csv
```

With both original sample datasets: Customers 2,020 rows, 144 flagged, 186 issue occurrences, 92.87%; Orders 8,080 rows, 578 flagged, 746 issue occurrences, 92.85%. Some rows have multiple issues. The engine and inference tests passed, PHP files linted, and the schema was checked with SQLite. The PHP environment used to prepare this patch does not have PDO SQLite, so the full local browser workflow must be tested before committing. No full security audit was performed.
