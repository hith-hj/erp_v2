import test from 'node:test';
import assert from 'node:assert/strict';
import materialPicker from '../../resources/js/material-picker.js';

function picker() {
    let selected = 'steel';
    const searches = [];
    const choices = [{ id: 'steel', name: 'Steel' }, { id: 'choc', name: 'Chocolate' }];
    const control = materialPicker({ choices: () => choices, selected: () => selected,
        label: id => choices.find(material => material.id === id)?.name ?? id,
        select: id => { selected = id; }, search: query => searches.push(query) });
    control.$nextTick = callback => callback();
    control.$refs = { input: { focus() {} }, list: { querySelector() { return null; } } };
    control.position = () => {};
    return { control, searches, selected: () => selected };
}

test('material picker filters names and submits only a chosen material ID', () => {
    const { control, selected, searches } = picker();
    assert.equal(control.selectedLabel(), 'Steel');
    control.openPicker();
    assert.deepEqual(searches, ['']);
    assert.equal(selected(), 'steel');
    control.type('CHOC');
    assert.equal(selected(), '');
    assert.deepEqual(control.matches(), [{ id: 'choc', name: 'Chocolate' }]);
    control.choose(control.matches()[0]);
    assert.equal(selected(), 'choc');
    assert.equal(control.selectedLabel(), 'Chocolate');
    assert.equal(control.open, false);
    control.destroy();
});

test('material picker keyboard navigation chooses results without submitting the form', () => {
    const { control, selected } = picker();
    let stopped = 0, prevented = 0;
    const key = value => control.keydown({ key: value, preventDefault() { prevented++; }, stopPropagation() { stopped++; } });
    key('ArrowDown');
    assert.equal(control.open, true);
    key('ArrowDown');
    assert.equal(control.highlighted, 1);
    key('Enter');
    assert.equal(selected(), 'choc');
    assert.equal(control.open, false);
    key('F2');
    key('Escape');
    assert.equal(control.open, false);
    assert.equal(stopped, 5);
    assert.equal(prevented, 5);
    control.destroy();
});
