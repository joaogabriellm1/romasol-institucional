import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { test } from 'node:test';
import { resolve } from 'node:path';

const php = process.env.PHP_BINARY || 'php';
function run(scenario = {}) {
  const result = spawnSync(php, ['-n', '-d', 'disable_functions=mail', resolve('tests/fixtures/form-routing.php')], {
    input: JSON.stringify(scenario), encoding: 'utf8', windowsHide: true,
    env: Object.fromEntries(Object.entries(process.env).filter(([key]) => !/^(SOLARZ_|LEAD_|CURRICULO_|CONTATO_)/.test(key))),
  });
  assert.equal(result.status, 0, result.stderr || result.error?.message);
  return JSON.parse(result.stdout);
}

test('contact uses the shared commercial recipient and CRM pipeline, ignoring the old override', () => {
  const result = run();
  assert.equal(result.status, 201);
  assert.equal(result.result.redirect, '/contato/obrigado/');
  assert.equal(result.emails[0].to, 'commercial@example.com');
  assert.equal(result.requests.at(-1).path, '/api/external/deal');
  assert.equal(result.requests.at(-1).body.pipelineId, 18542);
  assert.match(result.requests.at(-1).body.name, /Energia Solar/);
  assert.match(Buffer.from(result.emails[0].message.replace(/\s/g, ''), 'base64').toString(), /Preciso de um orçamento/);
});

test('contact follows changes to the shared pipeline and recipient', () => {
  const result = run({ env: { SOLARZ_PIPELINE_ID: '999', LEAD_NOTIFICATION_EMAIL: 'new@example.com' } });
  assert.equal(result.requests.at(-1).body.pipelineId, 999);
  assert.equal(result.emails[0].to, 'new@example.com');
});

test('simulator retains the original lead notification flow and shared settings', () => {
  const result = run({ type: 'simulator' });
  assert.equal(result.status, 201);
  assert.equal(result.result.ok, true);
  assert.equal(result.requests.at(-1).body.pipelineId, 18542);
  assert.equal(result.emails[0].to, 'commercial@example.com');
});

test('shared email-only test mode still works for contact without creating CRM records', () => {
  const result = run({ env: { LEAD_EMAIL_ONLY: 'true', SOLARZ_API_KEY: '' } });
  assert.equal(result.status, 201);
  assert.equal(result.result.mode, 'email_only');
  assert.equal(result.emails[0].to, 'commercial@example.com');
  assert.deepEqual(result.requests, []);
});

test('CRM outage still emails contact details and warns about the pending registration', () => {
  const result = run({ crmFailure: true });
  assert.equal(result.status, 202);
  assert.equal(result.result.crmSent, false);
  assert.equal(result.result.ok, true);
  assert.match(Buffer.from(result.emails[0].message.replace(/\s/g, ''), 'base64').toString(), /Registro no CRM pendente/);
});

test('failure of both contact channels returns a failure instead of a thank-you redirect', () => {
  const result = run({ crmFailure: true, emailFailure: true });
  assert.equal(result.status, 503);
  assert.equal(result.result.ok, false);
});

test('RH sends its attachment only to the RH recipient without depending on CRM credentials', () => {
  const result = run({ type: 'trabalhe-conosco', env: { SOLARZ_API_KEY: '', SOLARZ_PIPELINE_ID: 'invalid' } });
  assert.equal(result.status, 200);
  assert.equal(result.result.redirect, '/trabalhe-conosco/obrigado/');
  assert.deepEqual(result.requests, []);
  assert.equal(result.emails.length, 1);
  assert.equal(result.emails[0].to, 'rh@romasolengenharia.com.br');
  assert.match(result.emails[0].message, /filename="curriculo.pdf"/);
});

test('missing RH destination never falls back to the commercial email', () => {
  const result = run({ type: 'trabalhe-conosco', env: { CURRICULO_NOTIFICATION_EMAIL: '' } });
  assert.equal(result.status, 503);
  assert.deepEqual(result.requests, []);
  assert.deepEqual(result.emails, []);
});

test('newsletter sends only its email address to the commercial recipient without CRM', () => {
  const result = run({ type: 'newsletter', env: { SOLARZ_API_KEY: '' } });
  assert.equal(result.status, 200);
  assert.equal(result.result.ok, true);
  assert.deepEqual(result.requests, []);
  assert.equal(result.emails[0].to, 'commercial@example.com');
  const html = Buffer.from(result.emails[0].message.replace(/\s/g, ''), 'base64').toString();
  assert.match(html, /subscriber@example.com/);
  assert.doesNotMatch(html, /wa\.me/);
});

test('invalid newsletter email is rejected without delivery', () => {
  const result = run({ type: 'newsletter', validate: true, post: { email: 'invalid' } });
  assert.equal(result.status, 422);
  assert.deepEqual(result.requests, []);
  assert.deepEqual(result.emails, []);
});

test('RH still requires a curriculum attachment', () => {
  const result = run({ type: 'trabalhe-conosco', validate: true, post: {
    nome: 'Pessoa de teste', whatsapp: '(11) 98765-4321', email: 'person@example.com',
    cidade: 'Uberlândia', area: 'Engenharia',
  } });
  assert.equal(result.status, 422);
  assert.match(result.result.message, /currículo/);
  assert.deepEqual(result.requests, []);
  assert.deepEqual(result.emails, []);
});
