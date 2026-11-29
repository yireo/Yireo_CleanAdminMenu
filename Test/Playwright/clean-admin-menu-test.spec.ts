import {test, LUMA_THEME} from './lib/clean-admin-menu';
import {defineCleanAdminMenuTests} from './lib/clean-admin-menu-tests';

test.describe('Clean admin menu (Luma)', function () {
    defineCleanAdminMenuTests(LUMA_THEME);
});
