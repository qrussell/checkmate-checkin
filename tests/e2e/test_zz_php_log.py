"""Runs last (file name): nothing the other tests did left a PHP error,
warning, notice or deprecation from CheckMate in the site's debug.log."""
import os

from conftest import E2E_DIR, ROOT, SITE


def from_checkmate(line):
    """A log line about the plugin's own code (not WordPress core's, whose
    copy may sit inside this checkout in CI)."""
    if '/wp-content/plugins/checkmate-checkin/' in line or 'chkm_' in line:
        return True
    return ROOT + '/' in line and os.path.realpath(SITE) + '/' not in line


def test_no_php_errors_from_checkmate():
    with open(os.path.join(E2E_DIR, 'debug.log'), errors='replace') as f:
        lines = [line.rstrip() for line in f if from_checkmate(line)]
    assert not lines, 'PHP log:\n' + '\n'.join(lines[:30])
