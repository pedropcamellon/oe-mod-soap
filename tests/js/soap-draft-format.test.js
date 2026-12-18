const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync(
    path.join(__dirname, '../../public/assets/js/soap-draft-format.js'),
    'utf8'
);
const sandbox = {window: {}};
vm.runInNewContext(source, sandbox);
const format = sandbox.window.OeModSoap.format;

test('validates all four SOAP sections as strings', () => {
    assert.equal(format.hasSoapSections({
        subjective: 'S',
        objective: 'O',
        assessment: 'A',
        plan: 'P'
    }), true);
    assert.equal(format.hasSoapSections(null), false);
    assert.equal(format.hasSoapSections([]), false);
    assert.equal(format.hasSoapSections({subjective: 'S'}), false);
    assert.equal(format.hasSoapSections({
        subjective: 'S',
        objective: 1,
        assessment: 'A',
        plan: 'P'
    }), false);
});

test('fills SOAP fields only when they remain empty throughout generation', () => {
    const sections = {subjective: 'S', objective: 'O', assessment: 'A', plan: 'P'};
    const decision = format.decidePlacement(true, true, {sections: sections});
    assert.equal(decision.type, 'sections');
    assert.equal(decision.sections, sections);
    assert.equal(format.decidePlacement(false, true, {sections: sections, draft: 'labeled'}).type, 'draft');
    assert.equal(format.decidePlacement(true, false, {sections: sections, draft: 'labeled'}).type, 'draft');
});

test('keeps labeled drafts when fields are occupied and rejects unusable responses', () => {
    assert.equal(format.decidePlacement(false, false, {draft: 'labeled'}).text, 'labeled');
    assert.equal(format.decidePlacement(true, true, {}).type, 'failure');
    assert.equal(format.decidePlacement(true, true, null).type, 'failure');
});

test('formats SOAP labels and blank sections consistently', () => {
    assert.equal(format.formatSoapLabel('assessment'), 'Assessment');
    assert.equal(format.formatSoapLabel('other'), '');
    assert.equal(format.formatSoapDraft({
        subjective: ' S ',
        objective: '',
        assessment: 'A',
        plan: 'P'
    }), 'Subjective: S\n\nObjective:\n\nAssessment: A\n\nPlan: P');
});
