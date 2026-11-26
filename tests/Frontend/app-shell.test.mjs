import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const template = readFileSync(new URL('../../resources/views/partials/scripts.blade.php', import.meta.url), 'utf8');
const script = [...template.matchAll(/<script>([\s\S]*?)<\/script>/g)].at(-1)[1];

function shellFixture() {
    const document = {
        activeElement: null,
        documentElement: { dataset: {}, classList: { contains: () => false }, getAttribute: () => 'rtl', setAttribute(key, value) { this[key] = value; } },
        body: { style: {} },
        addEventListener(type, handler) {
            assert.equal(type, 'alpine:init');
            handler();
        },
    };
    const window = {
        location: { href: '/dashboard' },
        matchMedia: () => ({ matches: false }),
        __APP_NAV_SEARCH__: [
            { label: 'طلبات الزبائن', section: 'العمليات', url: '/customer-orders' },
            { label: 'إدارة الطلبات', section: 'العمليات', url: '/other' },
        ],
    };
    function control(visible = true) {
        return {
            focus() { document.activeElement = this; },
            getClientRects: () => visible ? [{ width: 36 }] : [],
        };
    }

    const drawerClose = control(), lastLink = control(), drawerToggle = control();
    const searchInput = control(), searchToggle = control();
    let shell;
    runInNewContext(script, {
        window, document, getComputedStyle: () => ({ visibility: 'visible' }),
        Alpine: { data: (_, factory) => { shell = factory(); } },
    });
    shell.$nextTick = callback => callback();
    shell.$refs = {
        drawerClose, drawerToggle, searchInput, searchToggle,
        sidebar: { querySelectorAll: () => [drawerClose, lastLink, control(false)] },
    };
    return { shell, document, window, drawerClose, drawerToggle, lastLink, searchInput, searchToggle };
}

test('navigation position toggles without losing the preferred sidebar style', () => {
    const { shell, document } = shellFixture();
    const saved = [];
    shell.pref = (key, value) => saved.push([key, value]);
    shell.iconsOnly = true;
    shell.mobileNav = false;
    shell.toggleNavigationLayout();
    assert.equal(document.documentElement.dataset.navigation, 'top');
    assert.equal(document.documentElement['data-sidebar'], 'labels');
    shell.toggleNavigationLayout();
    assert.equal(document.documentElement.dataset.navigation, 'side');
    assert.equal(document.documentElement['data-sidebar'], 'icons');
    assert.deepEqual(saved, [['erp.navigation', 'top'], ['erp.navigation', 'side']]);
});

test('the narrow RTL drawer moves focus inside, wraps tabbing and restores focus on Escape', () => {
    const { shell, document, drawerClose, drawerToggle, lastLink } = shellFixture();
    assert.equal(shell.mobileNav, true);
    assert.equal(shell.rtl, true);
    drawerToggle.focus();
    shell.toggleDrawer();
    assert.equal(document.activeElement, drawerClose);
    assert.equal(document.body.style.overflow, 'hidden');

    let prevented = 0;
    shell.keepDrawerFocus({ shiftKey: true, preventDefault: () => prevented++ });
    assert.equal(document.activeElement, lastLink);
    shell.keepDrawerFocus({ shiftKey: false, preventDefault: () => prevented++ });
    assert.equal(document.activeElement, drawerClose);
    assert.equal(prevented, 2);
    shell.closeAll();
    assert.equal(shell.drawerOpen, false);
    assert.equal(document.activeElement, drawerToggle);
    assert.equal(document.body.style.overflow, '');
});

test('Arabic page search supports focus, arrow selection, Enter and Escape', () => {
    const { shell, document, window, searchInput, searchToggle } = shellFixture();
    shell.toggleSearch();
    assert.equal(document.activeElement, searchInput);
    shell.searchTerm = 'العمليات';
    assert.equal(shell.hasSearchHits, true);
    shell.moveSearch(-1);
    assert.equal(shell.searchActive, 1);
    shell.moveSearch(1);
    assert.equal(shell.searchActive, 0);
    shell.goToHit();
    assert.equal(window.location.href, '/customer-orders');
    shell.dismissSearch();
    assert.equal(document.activeElement, searchToggle);
    assert.equal(shell.hasSearchHits, false);
});
