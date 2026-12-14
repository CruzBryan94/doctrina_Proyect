const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const window = {};
vm.runInNewContext(fs.readFileSync(require.resolve('../../public/js/date-entry.js'), 'utf8'), {
    window, document: {querySelectorAll: () => []},
});
const {format, readDate} = window.ArtemisDates;

test('day-first keyboard entry and paste preserve the calendar day', () => {
    for (const text of ['23062026', '23/06/2026', '23-6-2026', '23.06.2026', '2026-06-23']) {
        assert.equal(readDate(format(text)).iso, '2026-06-23');
    }
    assert.equal(readDate('1/2/2026').iso, '2026-02-01');
    assert.equal(readDate('29/02/2024').iso, '2024-02-29');
    assert.equal(readDate('').iso, '');
});

test('partial years, impossible dates and invalid limits do not produce ISO values', () => {
    for (const invalid of ['2','23/06/2','23/06/20','23/06/202','29/02/2025','31/04/2026','32/12/2026','00/01/2026','01/13/2026']) {
        assert.ok(readDate(invalid).error);
        assert.equal(readDate(invalid).iso, undefined);
    }
    assert.match(readDate('01/01/2025', '2025-02-01').error, /01\/02\/2025/);
    assert.match(readDate('02/01/2026', '', '2026-01-01').error, /01\/01\/2026/);
    assert.equal(readDate('01/01/2026','2026-01-01','2026-01-01').iso, '2026-01-01');
    assert.equal(readDate('01/01/2030').iso, '2030-01-01');
});
