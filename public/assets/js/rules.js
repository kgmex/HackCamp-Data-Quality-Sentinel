const ruleTypes = document.querySelectorAll('#rule-form input[name="type"]');
const columnGroup = document.querySelector('[data-rule-column]');
const ruleGroups = document.querySelectorAll('[data-rule-fields]');
const help = document.getElementById('rule-help');

const descriptions = {
    presence: 'Reject blank or whitespace-only values.',
    unique: 'Reject every occurrence of a duplicated value.',
    range: 'Accept finite numbers within the inclusive limits.',
    format: 'Check each value against the selected format.',
    foreign_key: 'Check that each value exists in another dataset.',
    data_type: 'Check that values match the selected type.',
    length: 'Check the number of characters in each value.',
    allowed: 'Accept only exact matches from the allowed list.',
    date: 'Check real calendar dates in the selected format.',
    duplicate_row: 'Reject all copies of identical complete records.'
};

function toggleGroup(group, visible) {
    group.hidden = !visible;
    group.querySelectorAll('input, select, textarea').forEach(field => {
        field.disabled = !visible;
    });
}

function updateRuleFields() {
    const type = document.querySelector('#rule-form input[name="type"]:checked')?.value || 'presence';
    toggleGroup(columnGroup, type !== 'duplicate_row');
    ruleGroups.forEach(group => {
        toggleGroup(group, group.dataset.ruleFields.split(' ').includes(type));
    });
    for (const id of ['min', 'max']) {
        const field = document.getElementById(id);
        field.step = type === 'length' ? '1' : 'any';
        if (type === 'length') {
            field.min = '0';
        } else {
            field.removeAttribute('min');
        }
    }
    help.textContent = descriptions[type] || '';
}

ruleTypes.forEach(field => field.addEventListener('change', updateRuleFields));
updateRuleFields();
