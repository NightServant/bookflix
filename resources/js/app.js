import { Alpine, Livewire } from '../../vendor/livewire/livewire/dist/livewire.esm';
// Flux's own script, bundled instead of @fluxScripts' PHP-served, uncompressed, parser-blocking tag. Imported before
// Livewire.start() so its `alpine:init` listener is in place when Alpine boots.
import '../../vendor/livewire/flux/dist/flux-lite.min.js';
import ui from '@alpinejs/ui';
import motionDirectives from './motion';
import components from './components';
import filterPanel from './filter-panel';
import book3d from './book-3d';
import bookScene from './book-scene';
import landing from './landing';
import versionChart from './version-chart';
import adminChart from './admin-chart';
import readerChrome from './reader/chrome';
import assistantAttach from './assistant-attach';
import settings from './settings';
import bulkUpload from './upload';
import registerRequestErrors from './request-errors';
import registerBusyGuard from './busy';

// Plugins must be registered before Livewire.start() boots Alpine.
Alpine.plugin(ui);
Alpine.plugin(motionDirectives);
Alpine.plugin(components);
Alpine.plugin(filterPanel);
Alpine.plugin(book3d);
Alpine.plugin(bookScene);
Alpine.plugin(landing);
Alpine.plugin(versionChart);
Alpine.plugin(adminChart);
Alpine.plugin(readerChrome);
Alpine.plugin(assistantAttach);
Alpine.plugin(settings);
Alpine.plugin(bulkUpload);

// A failed Livewire request ends in one readable toast, not the raw error modal (request-errors.js).
registerRequestErrors(Livewire);
registerBusyGuard();

Livewire.start();
