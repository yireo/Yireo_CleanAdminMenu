import {test, HYVA_THEME} from './lib/clean-admin-menu';
import {defineCleanAdminMenuTests} from './lib/clean-admin-menu-tests';

test.describe('Clean admin menu (Hyva)', function () {
    defineCleanAdminMenuTests(HYVA_THEME);
});
