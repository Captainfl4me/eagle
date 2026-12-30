import ast
import sys
import unittest
from pathlib import Path
from types import SimpleNamespace

source = Path(sys.argv.pop(1)) if len(sys.argv) > 1 else Path('/tmp/woob-src/modules/bp/pages/login.py')


class AppValidationExpired(Exception):
    pass


class FakeClock:
    def __init__(self):
        self.now = 0

    def time(self):
        return self.now

    def sleep(self, seconds):
        if self.now >= 300:
            raise AssertionError('polling did not stop at its deadline')
        self.now += seconds


class FakeBrowser:
    def __init__(self, response_url):
        self.calls = 0
        self.response = SimpleNamespace(page='response', url=response_url)

    def open(self, url, page):
        self.calls += 1
        return self.response


class FakePage:
    def __init__(self, response_url=None):
        self.polling_url = 'https://bank.example/polling'
        self.logger = SimpleNamespace(debug=lambda message: None)
        self.browser = FakeBrowser(response_url or self.polling_url)


def load_poll(clock):
    tree = ast.parse(source.read_text(), filename=str(source))
    polling_page = next(node for node in tree.body if isinstance(node, ast.ClassDef) and node.name == 'PollingPage')
    method = next(node for node in polling_page.body if isinstance(node, ast.FunctionDef) and node.name == 'poll')
    module = ast.fix_missing_locations(ast.Module(body=[method], type_ignores=[]))
    namespace = {
        'time': clock,
        'RawPage': object,
        'AppValidationExpired': AppValidationExpired,
    }
    exec(compile(module, str(source), 'exec'), namespace)
    return namespace['poll']


class PollingPageTest(unittest.TestCase):
    def test_poll_raises_after_thirty_calls_at_the_deadline(self):
        clock = FakeClock()
        page = FakePage()

        with self.assertRaises(AppValidationExpired):
            load_poll(clock)(page)

        self.assertEqual(30, page.browser.calls)
        self.assertEqual(300, clock.now)

    def test_poll_returns_immediately_when_the_url_changes(self):
        clock = FakeClock()
        page = FakePage('https://bank.example/validated')

        response = load_poll(clock)(page)

        self.assertIs(page.browser.response, response)
        self.assertEqual(1, page.browser.calls)
        self.assertEqual(0, clock.now)


if __name__ == '__main__':
    unittest.main()
