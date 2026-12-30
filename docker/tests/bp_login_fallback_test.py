import sys
import unittest
from pathlib import Path
from types import ModuleType, SimpleNamespace
from unittest.mock import patch

modules = ModuleType('woob_modules')
modules.__path__ = [str(Path(sys.argv.pop(1)).resolve())] if len(sys.argv) > 1 else ['/opt/woob-dev-modules']
sys.modules['woob_modules'] = modules

from woob.browser.selenium import SubSeleniumMixin
from woob.exceptions import BrowserUnavailable
from woob_modules.bp.browser import BPBrowser


class LoginFallbackTest(unittest.TestCase):
    def make_browser(self, page):
        browser = BPBrowser.__new__(BPBrowser)
        browser.logger = SimpleNamespace(warning=lambda message: None)
        browser.page = page
        browser.location_calls = []

        def location(url):
            browser.location_calls.append(url)

        browser.location = location

        return browser

    def test_missing_legacy_page_preserves_the_selenium_exception(self):
        browser = self.make_browser(page=None)
        original = BrowserUnavailable('original selenium failure')

        def fail_selenium_login(_):
            raise original

        with patch.object(SubSeleniumMixin, 'do_login', fail_selenium_login):
            with self.assertRaises(BrowserUnavailable) as caught:
                browser.login_without_2fa()

        self.assertIs(caught.exception, original)
        self.assertEqual([browser.login_url], browser.location_calls)

    def test_available_legacy_page_still_logs_in(self):
        class LegacyPage:
            logged_in = False

            def login(self):
                self.logged_in = True

        page = LegacyPage()
        browser = self.make_browser(page=page)
        browser.post_login_page = SimpleNamespace(is_here=lambda: False)
        browser.redirect_page = SimpleNamespace(is_here=lambda: False)
        browser.badlogin = SimpleNamespace(is_here=lambda: False)
        browser.disabled_account = SimpleNamespace(is_here=lambda: False)
        original = BrowserUnavailable('original selenium failure')

        def fail_selenium_login(_):
            raise original

        with patch.object(SubSeleniumMixin, 'do_login', fail_selenium_login):
            browser.login_without_2fa()

        self.assertTrue(page.logged_in)
        self.assertEqual([browser.login_url], browser.location_calls)


if __name__ == '__main__':
    unittest.main()
