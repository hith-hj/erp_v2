import './bootstrap';
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import { installConfirmations } from './confirmations';
import tenantDomain from './tenant-domain';

window.Alpine = Alpine;
Alpine.plugin(collapse);
Alpine.data('tenantDomain', tenantDomain);
Alpine.start();
installConfirmations(document);
