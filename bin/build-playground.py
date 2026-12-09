#!/usr/bin/env python3
"""Write docs/playground/blueprint.json: the WordPress Playground demo.

It installs the release zip of the version in checkmate-checkin.php and runs
playground/seed.php for sample families. Run after a release (the website MR
does) or after editing seed.php. Prints the "Try it" links.
"""
import json, os, re, urllib.parse

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
main = open(os.path.join(ROOT, 'checkmate-checkin.php')).read()
version = re.search(r'^\s*\*\s*Version:\s*(\S+)', main, re.M).group(1)
seed = open(os.path.join(ROOT, 'playground', 'seed.php')).read()

blueprint = {
    '$schema': 'https://playground.wordpress.net/blueprint-schema.json',
    'meta': {
        'title': 'CheckMate demo',
        'description': 'CheckMate %s with a Sunday kids workspace, sample families and two families checked in.' % version,
        'author': 'Cielo Cloud Plugins',
        'categories': ['Check-in'],
    },
    'landingPage': '/checkmate/app/',
    'preferredVersions': {'php': '8.3', 'wp': 'latest'},
    'login': True,
    'steps': [
        {'step': 'setSiteOptions', 'options': {
            'blogname': 'Grace Fellowship (CheckMate demo)',
            'permalink_structure': '/%postname%/',
            'timezone_string': 'America/Chicago',
        }},
        {'step': 'installPlugin',
         'pluginData': {'resource': 'url', 'url': 'https://github.com/qrussell/checkmate-checkin/releases/download/v%s/checkmate-checkin.zip' % version},
         'options': {'activate': True}},
        {'step': 'runPHP', 'code': seed},
    ],
}
out = os.path.join(ROOT, 'docs', 'playground', 'blueprint.json')
os.makedirs(os.path.dirname(out), exist_ok=True)
with open(out, 'w') as f:
    json.dump(blueprint, f, indent='\t', ensure_ascii=False)
    f.write('\n')
print('wrote docs/playground/blueprint.json for', version)
print('Try it (after the website is live):')
print('  https://playground.wordpress.net/?blueprint-url=https://checkmate.cielocloud.org/playground/blueprint.json')
print('Try it now (blueprint in the link):')
print('  https://playground.wordpress.net/#' + urllib.parse.quote(json.dumps(blueprint, separators=(',', ':')), safe=''))
