#!/usr/bin/env node
/**
 * Render .github/PULL_REQUEST_TEMPLATE/ckeditor-update.md for a request (state read from its ClickUp task).
 *   node Build/Scripts/ckeditor-pr-body.mjs <requestId>   (CLICKUP_API_TOKEN, CLICKUP_LIST_ID, RUN_URL env)
 */
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { loadState, findRequest } from './ckeditor-state.mjs';
import { isMain, versionFromJs, major } from './ckeditor-lib.mjs';

const UTILS = 'Resources/Public/Contrib/@ckeditor/ckeditor5-utils.js';

/** Bundled CKEditor version at a git ref. The publish job commits first, so HEAD^ is the branch and HEAD is the update. */
export function bundledVersion(ref, cwd = process.cwd()) {
  try {
    const src = execFileSync('git', ['show', `${ref}:${UTILS}`], { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
    return versionFromJs(src);
  } catch {
    return null;
  }
}

export function renderBody(template, r, env = process.env) {
  const t = r.tracks || {};
  const from = r.fromVersion;
  const to = r.targetVersion;
  const vars = {
    TARGET: to, FROM: from ?? 'n/a',
    V13_BRANCH: t['13.4']?.branch ?? 'n/a', V13_RELEASE: `${t['13.4']?.release ?? 'n/a'} (${t['13.4']?.releaseTag ?? '-'})`,
    V14_BRANCH: t['14.3']?.branch ?? 'n/a', V14_RELEASE: `${t['14.3']?.release ?? 'n/a'} (${t['14.3']?.releaseTag ?? '-'})`,
    MAJOR: (from && to ? major(from) !== major(to) : r.major) ? 'yes - draft PR, manual plugin review required' : 'no', RUN_URL: env.RUN_URL ?? 'n/a',
  };
  return template.replace(/\{\{(\w+)\}\}/g, (m, k) => (k in vars ? String(vars[k]) : m));
}

if (isMain(import.meta.url)) {
  const r = findRequest(await loadState(), process.argv[2]);
  if (!r) { console.error(`Request ${process.argv[2]} not found`); process.exit(1); }
  const cwd = process.env.EXT_DIR || '.';
  const fromGit = bundledVersion('HEAD^', cwd);
  const toGit = bundledVersion('HEAD', cwd);
  if (fromGit) r.fromVersion = fromGit;
  if (toGit) r.targetVersion = toGit;
  const tpl = fs.readFileSync(path.join(cwd, '.github/PULL_REQUEST_TEMPLATE/ckeditor-update.md'), 'utf8');
  process.stdout.write(renderBody(tpl, r));
}
