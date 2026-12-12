// End-to-end tests: real HTTP POST requests to the /graphql endpoint of the
// running wp-env development site (http://localhost:8890 by default).
//
//   npm run env:start && npm run test:e2e
//
// Requires Node.js 20+ (node:test and global fetch).

import { before, test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';

const BASE_URL = process.env.WP_BASE_URL ?? 'http://localhost:8890';
let fixtures;

before(() => {
  const output = execFileSync(
    'npx',
    ['wp-env', 'run', 'cli', '--env-cwd=wp-content/plugins/wp-graphql-crb', 'wp', 'eval-file', 'tests/e2e/seed.php'],
    { encoding: 'utf8', stdio: ['ignore', 'pipe', 'inherit'] },
  );
  const line = output.split('\n').find((l) => l.startsWith('E2E_FIXTURES='));
  assert.ok(line, `seed.php did not print fixtures:\n${output}`);
  fixtures = JSON.parse(line.slice('E2E_FIXTURES='.length));
});

async function graphql(query, variables = {}, { auth } = {}) {
  const headers = { 'Content-Type': 'application/json' };
  if (auth) {
    headers.Authorization = `Basic ${Buffer.from(`${auth.user}:${auth.password}`).toString('base64')}`;
  }
  const response = await fetch(`${BASE_URL}/graphql`, {
    method: 'POST',
    headers,
    body: JSON.stringify({ query, variables }),
  });
  assert.equal(response.status, 200, `HTTP ${response.status}: ${await response.clone().text()}`);
  const body = await response.json();
  assert.equal(body.errors, undefined, JSON.stringify(body.errors, null, 2));
  return body.data;
}

const POST_QUERY = `query ($id: ID!) {
  post(id: $id, idType: DATABASE_ID) { title crbText crbMap { lat lng address } }
}`;

test('anonymous POST /graphql returns Carbon Fields of a published post and theme options', async () => {
  const data = await graphql(`query ($id: ID!) {
    post(id: $id, idType: DATABASE_ID) { crbText crbMap { lat lng address } }
    crbThemeOptions { crbSiteTagline }
  }`, { id: fixtures.published });

  assert.equal(data.post.crbText, 'public value');
  assert.deepEqual(data.post.crbMap, { lat: -23.62, lng: -45.41, address: 'Caraguatatuba, SP' });
  assert.equal(data.crbThemeOptions.crbSiteTagline, 'Served over HTTP');
});

test('anonymous POST /graphql does not leak Carbon Fields of protected or draft posts', async () => {
  const isProtected = await graphql(POST_QUERY, { id: fixtures.protected });
  assert.equal(isProtected.post.title, 'E2E protected');
  assert.equal(isProtected.post.crbText, null);

  const draft = await graphql(POST_QUERY, { id: fixtures.draft });
  assert.equal(draft.post, null);
});

test('authenticated POST /graphql (application password) reads protected and draft posts', async () => {
  const auth = { user: fixtures.adminLogin, password: fixtures.appPassword };

  const viewer = await graphql('{ viewer { username } }', {}, { auth });
  assert.equal(viewer.viewer?.username, fixtures.adminLogin, 'the application password should authenticate');

  const isProtected = await graphql(POST_QUERY, { id: fixtures.protected }, { auth });
  assert.equal(isProtected.post.crbText, 'protected secret');

  const draft = await graphql(POST_QUERY, { id: fixtures.draft }, { auth });
  assert.equal(draft.post.crbText, 'draft secret');
});
