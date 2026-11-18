import './bootstrap';
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import { installConfirmations } from './confirmations';
import tenantDomain from './tenant-domain';
import tradeLines from './trade-lines';
import materialPicker from './material-picker';
import recordTabs from './record-tabs';
import partnerCash from './partner-cash';

window.Alpine = Alpine;
Alpine.plugin(collapse);
Alpine.data('tenantDomain', tenantDomain);
Alpine.data('tradeLines', tradeLines);
Alpine.data('materialPicker', materialPicker);
Alpine.data('recordTabs', recordTabs);
Alpine.data('partnerCash', partnerCash);
Alpine.start();
installConfirmations(document);
