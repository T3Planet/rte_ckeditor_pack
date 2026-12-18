import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const JWT_SRC = path.join(ROOT, 'Libraries/firebase/php-jwt/src');
const hasPhp = spawnSync('php', ['-v']).status === 0;

test('firebase/php-jwt is vendored for non-Composer TER installs', () => {
  assert.ok(fs.existsSync(path.join(JWT_SRC, 'JWT.php')));
  assert.ok(fs.existsSync(path.join(ROOT, 'Libraries/firebase/php-jwt/LICENSE')));
  const emconf = fs.readFileSync(path.join(ROOT, 'ext_emconf.php'), 'utf8');
  assert.match(emconf, /Firebase\\\\JWT\\\\'\s*=>\s*'Libraries\/firebase\/php-jwt\/src'/);
  const composer = JSON.parse(fs.readFileSync(path.join(ROOT, 'composer.json'), 'utf8'));
  assert.equal(composer.require['firebase/php-jwt'], '^6.0');
  // Composer must not also PSR-4-map the Libraries copy (duplicate loaders).
  assert.equal(composer.autoload?.['psr-4']?.['Firebase\\JWT\\'], undefined);
});

test('vendored JWT encodes without Composer vendor autoload', { skip: !hasPhp && 'php not installed' }, () => {
  const fixture = path.join(ROOT, 'Tests/Automation/Fixtures/jwt-libraries-autoload.php');
  const r = spawnSync('php', [fixture], { encoding: 'utf8' });
  assert.equal(r.status, 0, r.stderr || r.stdout);
  assert.equal(r.stdout.trim(), '1');
});
