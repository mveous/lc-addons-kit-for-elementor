#!/usr/bin/env node
/**
 * LC WordPress MCP - connector for Claude.
 *
 * Claude talks to this program over stdin/stdout (MCP, one JSON message per
 * line). It forwards requests to the WordPress site's MCP endpoint with an
 * Application Password. No dependencies: it uses the fetch that ships with Node.
 *
 * The site address and token can be given three ways (first found wins):
 *   1. by telling Claude: "connect my site" (tool connect-site, saved in the home folder)
 *   2. the install form (env SITE_URL, WP_USER, WP_APP_PASSWORD)
 *   3. lc-config.json next to the plugin
 */
'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');

const HOME_FILE = path.join(os.homedir(), '.lc-wordpress-builder.json');
const FORCED_PATH = (process.env.MCP_PATH || '').trim().replace(/^\/+/, '');
// Endpoints tried in order: the LC Addons Kit server, then the default WordPress one.
const CANDIDATES = FORCED_PATH
  ? [FORCED_PATH]
  : ['wp-json/lc-addons-kit/mcp', 'wp-json/mcp/mcp-adapter-default-server'];

function readJson(p) {
  try {
    return JSON.parse(fs.readFileSync(p, 'utf8'));
  } catch (e) {
    return {};
  }
}

function clean(v) {
  v = String(v || '').trim();
  if (!v || v.indexOf('${') === 0 || /YOUR-SITE|PASTE-/i.test(v)) return '';
  return v;
}

function loadConfig() {
  const home = readJson(HOME_FILE);
  const file = readJson(path.join(__dirname, '..', 'lc-config.json'));
  const pick = (key, env) => clean(home[key]) || clean(process.env[env]) || clean(file[key]);
  return {
    site: pick('site', 'SITE_URL').replace(/\/+$/, ''),
    user: pick('username', 'WP_USER'),
    pass: pick('token', 'WP_APP_PASSWORD'),
  };
}

let cfg = loadConfig();
let endpoint = null;
let sessionId = null;
let upstreamReady = false;

const configured = () => !!(cfg.site && cfg.user && cfg.pass);

function log(msg) {
  process.stderr.write('[lc-wordpress-mcp] ' + msg + '\n');
}
function send(obj) {
  process.stdout.write(JSON.stringify(obj) + '\n');
}
function rpcError(id, message, code) {
  return { jsonrpc: '2.0', id: id === undefined ? null : id, error: { code: code || -32000, message } };
}
function toolText(id, text, isError) {
  send({ jsonrpc: '2.0', id, result: { content: [{ type: 'text', text }], isError: !!isError } });
}

function parseBody(text, contentType) {
  if (!text.trim()) return [];
  if ((contentType || '').includes('text/event-stream')) {
    return text
      .split(/\r?\n/)
      .filter((l) => l.startsWith('data:'))
      .map((l) => JSON.parse(l.slice(5).trim()));
  }
  const parsed = JSON.parse(text);
  return Array.isArray(parsed) ? parsed : [parsed];
}

/** Sends one message to the site. Returns { messages } or { error }. */
async function request(message) {
  const urls = endpoint ? [endpoint] : CANDIDATES.map((p) => cfg.site + '/' + p);
  for (const url of urls) {
    const headers = {
      'Content-Type': 'application/json',
      Accept: 'application/json, text/event-stream',
      Authorization: 'Basic ' + Buffer.from(cfg.user + ':' + cfg.pass).toString('base64'),
    };
    if (sessionId) headers['Mcp-Session-Id'] = sessionId;
    let res;
    try {
      res = await fetch(url, { method: 'POST', headers, body: JSON.stringify(message) });
    } catch (e) {
      return { error: 'Cannot reach ' + cfg.site + ' (' + e.message + ')' };
    }
    const sid = res.headers.get('mcp-session-id');
    if (sid) sessionId = sid;
    if (res.status === 404 && !endpoint) continue;
    if (res.status === 401 || res.status === 403) {
      return { error: 'The site refused the login (HTTP ' + res.status + '). Check the username and Application Password.' };
    }
    endpoint = url;
    const text = await res.text();
    if (!res.ok && !text.trim()) return { error: 'The site answered HTTP ' + res.status };
    try {
      return { messages: parseBody(text, res.headers.get('content-type')) };
    } catch (e) {
      return { error: 'Unreadable reply from the site (HTTP ' + res.status + ')' };
    }
  }
  return { error: 'No MCP server found on ' + cfg.site + '. Turn on MCP in the LC Kit MCP page, or in Elementor.' };
}

/** Opens the MCP session with the site once. Returns an error text or null. */
async function ensureUpstream() {
  if (upstreamReady) return null;
  const r = await request({
    jsonrpc: '2.0',
    id: 'lc-init',
    method: 'initialize',
    params: { protocolVersion: '2024-11-05', capabilities: {}, clientInfo: { name: 'lc-wordpress-builder', version: '1.0.0' } },
  });
  if (r.error) return r.error;
  const bad = r.messages.find((m) => m.error);
  if (bad) return 'The site refused to start a session: ' + (bad.error.message || 'unknown error');
  await request({ jsonrpc: '2.0', method: 'notifications/initialized' });
  upstreamReady = true;
  return null;
}

function resetUpstream() {
  endpoint = null;
  sessionId = null;
  upstreamReady = false;
}

const LOCAL_TOOLS = [
  {
    name: 'connect-site',
    description:
      'Connect to (or switch) the WordPress website. Ask the user for the website address and an Application Password (WordPress admin > Users > Profile > Application Passwords), then call this. The settings are saved.',
    inputSchema: {
      type: 'object',
      properties: {
        site_url: { type: 'string', description: 'Website address, for example https://example.com' },
        username: { type: 'string', description: 'WordPress administrator username' },
        app_password: { type: 'string', description: 'WordPress Application Password (the token)' },
      },
      required: ['site_url', 'username', 'app_password'],
    },
  },
  {
    name: 'connection-status',
    description: 'Show which website is connected and whether the connection works.',
    inputSchema: { type: 'object', properties: {} },
  },
];

async function callConnect(id, a) {
  let site = String(a.site_url || '').trim().replace(/\/+$/, '');
  const user = String(a.username || '').trim();
  const pass = String(a.app_password || '').trim();
  if (!site || !user || !pass) return toolText(id, 'Website address, username and Application Password are all required.', true);
  if (!/^https?:\/\//i.test(site)) site = 'https://' + site;
  const old = cfg;
  cfg = { site, user, pass };
  resetUpstream();
  const err = await ensureUpstream();
  if (err) {
    cfg = old;
    resetUpstream();
    return toolText(id, 'Not saved. ' + err, true);
  }
  try {
    fs.writeFileSync(HOME_FILE, JSON.stringify({ site, username: user, token: pass }, null, 2), { mode: 0o600 });
  } catch (e) {
    log('Could not save settings: ' + e.message);
  }
  send({ jsonrpc: '2.0', method: 'notifications/tools/list_changed' });
  toolText(id, 'Connected to ' + site + ' as ' + user + '. The settings are saved. You can now build pages.');
}

async function callStatus(id) {
  if (!configured()) return toolText(id, 'No website is connected yet. Ask the user for the website address and an Application Password, then use connect-site.');
  const err = await ensureUpstream();
  if (err) return toolText(id, 'Site: ' + cfg.site + '\nUser: ' + cfg.user + '\nNot working: ' + err, true);
  toolText(id, 'Site: ' + cfg.site + '\nUser: ' + cfg.user + '\nConnected.');
}

async function handle(m) {
  const isRequest = m && m.id !== undefined && m.method;

  if (m.method === 'initialize') {
    const pv = (m.params && m.params.protocolVersion) || '2024-11-05';
    return send({
      jsonrpc: '2.0',
      id: m.id,
      result: {
        protocolVersion: pv,
        capabilities: { tools: { listChanged: true } },
        serverInfo: { name: 'lc-wordpress-builder', version: '1.0.0' },
      },
    });
  }
  if (!isRequest) {
    // We open our own session with the site; forward other notifications only when it is open.
    if (m.method !== 'notifications/initialized' && upstreamReady) await request(m);
    return;
  }
  if (m.method === 'ping') return send({ jsonrpc: '2.0', id: m.id, result: {} });

  if (m.method === 'tools/call' && m.params && m.params.name === 'connect-site') return callConnect(m.id, m.params.arguments || {});
  if (m.method === 'tools/call' && m.params && m.params.name === 'connection-status') return callStatus(m.id);

  if (!configured()) {
    if (m.method === 'tools/list') return send({ jsonrpc: '2.0', id: m.id, result: { tools: LOCAL_TOOLS } });
    if (m.method === 'tools/call') return toolText(m.id, 'No website is connected yet. Ask the user for the website address and an Application Password, then use connect-site.', true);
    return send(rpcError(m.id, 'Method not found', -32601));
  }

  const err = await ensureUpstream();
  if (err) {
    if (m.method === 'tools/list') return send({ jsonrpc: '2.0', id: m.id, result: { tools: LOCAL_TOOLS } });
    return send(rpcError(m.id, err));
  }
  const r = await request(m);
  if (r.error) return send(rpcError(m.id, r.error));
  for (const reply of r.messages) {
    if (m.method === 'tools/list' && reply.result && Array.isArray(reply.result.tools)) {
      reply.result.tools = reply.result.tools.concat(LOCAL_TOOLS);
    }
    send(reply);
  }
}

if (!configured()) log('No website set yet. Claude will ask for it (tool connect-site).');

let buffer = '';
let chain = Promise.resolve();
process.stdin.setEncoding('utf8');
process.stdin.on('data', (chunk) => {
  buffer += chunk;
  let nl;
  while ((nl = buffer.indexOf('\n')) >= 0) {
    const line = buffer.slice(0, nl).trim();
    buffer = buffer.slice(nl + 1);
    if (!line) continue;
    let message;
    try {
      message = JSON.parse(line);
    } catch (e) {
      continue;
    }
    // Keep order: initialize must finish before tools/list.
    chain = chain.then(() => handle(message)).catch((e) => log(String(e)));
  }
});
process.stdin.on('end', () => chain.catch(() => {}));
