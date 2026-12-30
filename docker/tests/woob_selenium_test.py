import sys
from types import ModuleType

modules = ModuleType('woob_modules')
modules.__path__ = ['/opt/woob-dev-modules']
sys.modules['woob_modules'] = modules

from woob_modules.bp.browser import BPSeleniumBrowser


class Value:
    def __init__(self, value):
        self.value = value

    def get(self):
        return self.value


config = {
    'login': Value('0000000000'),
    'password': Value('000000'),
    'resume': Value(None),
}
browser = BPSeleniumBrowser(config)
try:
    browser.driver.get('data:text/html,<title>Woob%20Selenium%204</title>')
    assert browser.driver.title == 'Woob Selenium 4', browser.driver.title
    print('BROWSER_TITLE=' + browser.driver.title)
finally:
    browser.deinit()
