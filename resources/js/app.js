import './bootstrap';
import ledgerEntries from './ledger-entries';
import personalNotes from './personal-notes';
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import { installConfirmations } from './confirmations';
import tenantDomain from './tenant-domain';
import tradeLines from './trade-lines';
import tradePayment from './trade-payment';
import materialPicker from './material-picker';
import materialTree from './material-tree';
import recordTabs from './record-tabs';
import partnerCash from './partner-cash';
import dashboardSearch from './dashboard-search';
import customerRequestReview from './customer-request-review';
import inventoryValuation from './inventory-valuation';
import { installPrinting } from './printing';

const appSetupCodes = document.querySelectorAll('[data-app-setup-qr]');
if (appSetupCodes.length > 0) {
    import('qrcode').then(({ default: qrCode }) => {
        for (const canvas of appSetupCodes) {
            qrCode.toCanvas(canvas, canvas.dataset.appSetupQr, { width: 160 })
                .catch(() => { canvas.hidden = true; });
        }
    }).catch(() => {
        for (const canvas of appSetupCodes) canvas.hidden = true;
    });
}

window.Alpine = Alpine;
Alpine.plugin(collapse);
Alpine.data('ledgerEntries', ledgerEntries);
Alpine.data('tenantDomain', tenantDomain);
Alpine.data('tradeLines', tradeLines);
Alpine.data('tradePayment', tradePayment);
Alpine.data('materialPicker', materialPicker);
Alpine.data('materialTree', materialTree);
Alpine.data('recordTabs', recordTabs);
Alpine.data('partnerCash', partnerCash);
Alpine.data('dashboardSearch', dashboardSearch);
Alpine.data('customerRequestReview', customerRequestReview);
Alpine.data('inventoryValuation', inventoryValuation);
Alpine.data('personalNotes', personalNotes);
Alpine.start();
installConfirmations(document);
installPrinting();
