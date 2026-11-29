#!/bin/bash
set -e
MODULE_DIR=$(cd "$(dirname "$(readlink -f "$0")")" && pwd)

composer config repositories.yireo-clean-admin-menu-test-fixture path "$MODULE_DIR/Test/Fixture/CleanAdminMenuTestFixture"
composer show yireo/magento2-clean-admin-menu-test-fixture >/dev/null 2>&1 \
  || composer require -n -- yireo/magento2-clean-admin-menu-test-fixture:@dev
bin/magento module:enable Yireo_CleanAdminMenuTestFixture
