<?php
use App\Services\ValidationService;

/** @var array $dataset */
/** @var array $columns */
/** @var array $rules */
/** @var array $runs */
/** @var array $references */
/** @var string $csrf */
/** @var array|null $notice */
$base = '/datasets/' . (int) $dataset['id'];
?>

<section class="workspace-section section-gap" id="checks" aria-labelledby="checks-heading">
    <div class="workspace-heading">
        <div>
            <h2 id="checks-heading">Validation checks</h2>
            <p class="muted">Choose the checks your data needs, then run them together.</p>
        </div>
    </div>
    <?php if (!empty($notice)): ?>
        <div class="alert <?= $notice['error'] ? 'alert-error' : 'alert-success' ?>" role="<?= $notice['error'] ? 'alert' : 'status' ?>"><?= e($notice['message']) ?></div>
    <?php endif; ?>
    <div class="panel padded-panel">
        <form method="post" action="<?= e($base) ?>/rules" class="form-stack" id="rule-form">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <?php $checkDescriptions = [
                'presence' => 'Find empty values',
                'unique' => 'Find repeated values',
                'range' => 'Check numeric limits',
                'format' => 'Check emails, phones and more',
                'foreign_key' => 'Match values in another dataset',
                'data_type' => 'Check numbers, text and more',
                'length' => 'Check character counts',
                'allowed' => 'Check a list of accepted values',
                'date' => 'Find invalid dates',
                'duplicate_row' => 'Find identical records',
            ]; ?>
            <fieldset class="check-picker">
                <legend>1. Choose a check</legend>
                <div class="check-grid">
                    <?php foreach (ValidationService::TYPES as $key => $label): ?>
                        <label class="check-choice">
                            <input type="radio" name="type" value="<?= e($key) ?>" <?= $key === 'presence' ? 'checked' : '' ?> required>
                            <span><strong><?= e($label) ?></strong><small><?= e($checkDescriptions[$key]) ?></small></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <fieldset class="check-settings">
                <legend>2. Configure the check</legend>
                <p id="rule-help" class="rule-help muted" aria-live="polite"></p>
                <div data-rule-column>
                    <label for="column_position">Column</label>
                    <select id="column_position" name="column_position" required>
                        <option value="">Choose a column</option>
                        <?php foreach ($columns as $column): ?>
                            <option value="<?= (int) $column['position'] ?>"><?= e($column['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div data-rule-fields="range length" hidden>
                    <label for="min">Minimum</label>
                    <input type="number" step="any" name="min" id="min" required disabled>
                    <label for="max">Maximum</label>
                    <input type="number" step="any" name="max" id="max" required disabled>
                </div>

                <div data-rule-fields="format" hidden>
                    <label for="format">Expected format</label>
                    <select name="format" id="format" required disabled>
                        <?php foreach (ValidationService::FORMATS as $key => $label): ?>
                            <option value="<?= e($key) ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div data-rule-fields="foreign_key" hidden>
                    <label for="reference">Reference dataset and column</label>
                    <select name="reference" id="reference" required disabled>
                        <option value="">Select a reference column</option>
                        <?php foreach ($references as $reference): ?>
                            <optgroup label="<?= e($reference['dataset']['name']) ?> (<?= e($reference['dataset']['original_filename']) ?>)">
                                <?php foreach ($reference['columns'] as $column): ?>
                                    <option value="<?= (int) $reference['dataset']['id'] ?>:<?= (int) $column['position'] ?>"><?= e($column['name']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$references): ?>
                        <p class="muted rule-help">Upload another dataset to use this check.</p>
                    <?php endif; ?>
                </div>

                <div data-rule-fields="data_type" hidden>
                    <label for="data_type">Expected data type</label>
                    <select name="data_type" id="data_type" required disabled>
                        <?php foreach (ValidationService::DATA_TYPES as $key => $label): ?>
                            <option value="<?= e($key) ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div data-rule-fields="allowed" hidden>
                    <label for="allowed_values">Allowed values (one per line)</label>
                    <textarea name="allowed_values" id="allowed_values" rows="5" maxlength="20000" required disabled placeholder="Pending&#10;Completed&#10;Cancelled"></textarea>
                </div>

                <div data-rule-fields="date" hidden>
                    <label for="date_format">Date format</label>
                    <select name="date_format" id="date_format" required disabled>
                        <?php foreach (ValidationService::DATE_FORMATS as $key => $label): ?>
                            <option value="<?= e($key) ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

            </fieldset>
            <div class="check-add-actions">
                <button type="submit" name="action" value="add" class="btn">Add check</button>
                <button type="submit" name="action" value="add_and_run" class="btn btn-primary">Add &amp; run</button>
                <span class="muted">Run now or add more checks first.</span>
            </div>
        </form>
        <noscript><p class="alert alert-error">Enable JavaScript to configure all check types.</p></noscript>
    </div>

    <section class="panel section-gap workspace-section" id="active-checks" aria-labelledby="active-heading">
        <div class="panel-heading">
            <div>
                <h2 id="active-heading">Active checks (<?= count($rules) ?>)</h2>
                <p class="muted">These checks will be applied to the whole dataset.</p>
            </div>
            <form method="post" action="<?= e($base) ?>/validate">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <button class="btn btn-primary" type="submit" <?= !$rules ? 'disabled' : '' ?>>Run all checks</button>
            </form>
        </div>
        <div class="rule-list">
            <?php if (!$rules): ?>
                <p class="table-placeholder">No checks added yet. Choose a check above to get started.</p>
            <?php endif; ?>
            <?php foreach ($rules as $rule): ?>
                <div class="rule-item">
                    <div>
                        <strong><?= e(ValidationService::TYPES[$rule['type']]) ?> · <?= e($rule['column_name']) ?></strong>
                        <p class="muted"><?= e(ValidationService::description($rule['type'], $rule['config'])) ?></p>
                    </div>
                    <form method="post" action="<?= e($base) ?>/rules/<?= (int) $rule['id'] ?>/delete">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <button type="submit" class="btn btn-sm btn-ghost danger-text">Remove</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="rule-note muted">Use Presence for required fields. Other column checks skip blanks. Duplicate row compares complete records.</p>
    </section>
</section>

<script src="/assets/js/rules.js" defer></script>
