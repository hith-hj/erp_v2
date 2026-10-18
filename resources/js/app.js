import './bootstrap';
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import { installConfirmations } from './confirmations';

window.Alpine = Alpine;
Alpine.plugin(collapse);
Alpine.start();
installConfirmations(document);
