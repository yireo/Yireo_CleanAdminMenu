case "${GITHUB_JOB:-${CI_JOB_NAME:-}}" in playwright*)
  composer config repositories.local-source path "$PACKAGE_SOURCE"
  composer config repositories.local-source-fixture path "$PACKAGE_SOURCE/Test/Fixture/CleanAdminMenuTestFixture"
  composer require -n -- yireo/magento2-clean-admin-menu:@dev yireo/magento2-clean-admin-menu-test-fixture:@dev
  ;;
esac
