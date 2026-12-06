// Progressive enhancement entry point. Every page works without this file.
import './ui/sidebar.js';
import './ui/prefs.js';
import './ui/toast.js';
import './ui/dialog.js';
import './ui/select.js';
import { labelTables } from './ui/tables.js';
import './ui/employee-search.js';
import './ui/charts.js';

labelTables(document);
