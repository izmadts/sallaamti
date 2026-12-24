import './bootstrap';

import Alpine from 'alpinejs';
import { enablePushNotifications } from './push';
import './smart-inputs';

window.Alpine = Alpine;
window.enablePushNotifications = enablePushNotifications;

Alpine.start();
