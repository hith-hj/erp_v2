import test from 'node:test';
import assert from 'node:assert/strict';
import materialTree from '../../resources/js/material-tree.js';

test('live material search reveals every matching path and restores open branches when cleared', () => {
    const rows = [
        ['steel', '', 'Steel'],
        ['rolled', 'steel', 'Rolled sheets'],
        ['thin', 'rolled', 'Thin gauge'],
        ['thick', 'rolled', 'Thick gauge'],
        ['copper', '', 'Copper', 'true'],
        ['copper-thin', 'copper', 'Thin copper wire'],
        ['wood', '', 'Wood'],
        ['oak', 'wood', 'Oak'],
        ['angle', 'steel', 'Angle (L) and (l)'],
    ].map(([materialId, materialParent, materialName, materialOpen]) => ({
        dataset: { materialId, materialParent, materialName, materialOpen },
    }));
    const input = { value: 'THI', focus() {} };
    const tree = materialTree();
    tree.$el = { querySelectorAll: () => rows, querySelector: () => input };
    tree.$refs = { search: input };
    tree.init();

    assert.equal(tree.isVisible('thick'), true);
    tree.filter(' THIN ');
    tree.collapseAll();
    assert.deepEqual(new Set(tree.visibleNodes), new Set(['steel', 'rolled', 'thin', 'copper', 'copper-thin']));
    assert.equal(tree.isOpen('steel'), true);
    assert.equal(tree.isOpen('rolled'), true);
    assert.equal(tree.isOpen('copper'), true);
    assert.equal(tree.isVisible('wood'), false);
    assert.deepEqual(tree.highlights.get('thin').filter(part => part.match).map(part => part.text), ['Thin']);
    assert.equal(tree.highlights.has('rolled'), false);
    assert.equal(tree.highlights.has('steel'), false);

    tree.filter('(l)');
    assert.deepEqual(tree.highlights.get('angle').filter(part => part.match).map(part => part.text), ['(L)', '(l)']);

    tree.filter('unlisted');
    assert.equal(tree.visibleNodes.size, 0);
    assert.equal(tree.highlights.size, 0);
    tree.clearSearch();
    assert.equal(input.value, '');
    assert.equal(tree.isVisible('wood'), true);
    assert.equal(tree.isOpen('steel'), false);
    assert.equal(tree.isOpen('copper'), true);
    tree.toggleBranch('wood');
    assert.equal(tree.isOpen('wood'), true);
    assert.equal(tree.isOpen('copper'), true);

    tree.expandAll();
    assert.deepEqual(tree.openBranches, new Set(['steel', 'rolled', 'copper', 'wood']));
    tree.collapseAll();
    assert.equal(tree.openBranches.size, 0);
});
