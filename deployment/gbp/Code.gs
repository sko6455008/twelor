// twelor.jp GUEST専用。単独のApps Scriptプロジェクトに貼り付けてください。
// checkSetup は照合のみ。startAutoPost が明示的に実行されるまで投稿しません。
const SITE = 'twelor.jp';
const SALONS = {
  'fascina.jp': {brand: /fascina|ファッシーナ/i, street: /(?:^|[^東西南北])池袋2-40-13(?![0-9])/, label: 'Fascina（池袋2-40-13）'},
  'twelor.jp': {brand: /twelor|トゥエラ/i, street: /西池袋5-2-3(?![0-9])/, label: 'Twelor（西池袋5-2-3）'}
};
const SALON = SALONS[SITE];
const KEY = 'guest:' + SITE + ':';
const FEED = 'https://' + SITE + '/guest-nail-feed/';
const LINK = 'https://' + SITE + '/gallery_guest_nail/list/?gbp_guest=';
const ACCOUNT_API = 'https://mybusinessaccountmanagement.googleapis.com/v1/';
const LOCATION_API = 'https://mybusinessbusinessinformation.googleapis.com/v1/';
const POST_API = 'https://mybusiness.googleapis.com/v4/';
const MASK = 'name,title,websiteUri,storefrontAddress';
const DAY = 86400;
const now_ = () => Math.floor(Date.now() / 1000);
const props_ = () => PropertiesService.getScriptProperties();
const state_ = key => JSON.parse(props_().getProperty(KEY + key) || 'null');
const store_ = (key, value) => props_().setProperty(KEY + key, JSON.stringify(value));

function locked_(callback) {
  const lock = LockService.getScriptLock();
  if (!lock.tryLock(3000)) throw new Error('同時実行を停止しました。');
  try { return callback(); } finally { lock.releaseLock(); }
}

// Only fixed Google hosts receive an Authorization header. Never follow redirects.
function request_(url, google, body) {
  if (google ? ![ACCOUNT_API, LOCATION_API, POST_API].some(base => url.startsWith(base))
             : !url.startsWith(FEED + '?')) throw new Error('接続先が不正です。');
  const options = {method: 'get', followRedirects: false, validateHttpsCertificates: true,
    muteHttpExceptions: true, headers: {Accept: 'application/json'}};
  if (google) options.headers.Authorization = 'Bearer ' + ScriptApp.getOAuthToken();
  if (body) {
    if (!google || !url.startsWith(POST_API) || !url.endsWith('/localPosts')) throw new Error('送信先が不正です。');
    options.method = 'post';
    options.contentType = 'application/json; charset=utf-8';
    options.payload = JSON.stringify(body);
  }
  let response;
  try { response = UrlFetchApp.fetch(url, options); }
  catch (_) { throw new Error((google ? 'Google' : 'サイト') + ' 通信エラー'); }
  const code = response.getResponseCode();
  if (google && body && (code < 200 || code >= 300)) console.log('GBP POST ' + postFailureCodes_(response));
  if (code < 200 || code >= 300) throw new Error((google ? 'Google' : 'サイト') + ' HTTP ' + code);
  try { return JSON.parse(response.getContentText('UTF-8')); }
  catch (_) { throw new Error('応答がJSONではありません。'); }
}

function list_(url, field) {
  const all = [];
  let token = '';
  for (let page = 0; page < 30; ++page) {
    const data = request_(url + (token ? '&pageToken=' + encodeURIComponent(token) : ''), true);
    if (data[field] && !Array.isArray(data[field])) throw new Error('Googleの一覧形式が不正です。');
    all.push(...(data[field] || []));
    token = data.nextPageToken;
    if (!token) return all;
  }
  throw new Error('照合対象が多すぎるため停止しました。');
}

function isSalon_(shop) {
  const address = shop.storefrontAddress || {};
  const street = [address.locality, address.sublocality, ...(address.addressLines || [])]
    .join(' ').normalize('NFKC').replace(/\s+(?=\d+\s*(?:[Ff]\b|階))/g, '/')
    .replace(/\s/g,'').replace(/丁目|番地?の?|[ー－―‐‑–—−]/g, '-');
  const host = /^https?:\/\/(?:www\.)?([a-z0-9.-]+)(?:[/?#]|$)/i.exec(shop.websiteUri || '');
  return Boolean(host && host[1].toLowerCase() === SITE &&
    SALON.brand.test((shop.title || '').normalize('NFKC')) && SALON.street.test(street)
    && (!address.regionCode || address.regionCode === 'JP'));
}

function findTarget_() {
  const hits = {};
  let denied = 0;
  for (const account of list_(ACCOUNT_API + 'accounts?pageSize=20', 'accounts')) {
    if (!/^accounts\/[0-9]+$/.test(account.name)) continue;
    let locations;
    try { locations = list_(LOCATION_API + account.name + '/locations?pageSize=100&readMask=' + MASK, 'locations'); }
    catch (e) { if (e.message === 'Google HTTP 403') { denied++; continue; } throw e; }
    for (const shop of locations) {
      if (/^locations\/[0-9]+$/.test(shop.name) && isSalon_(shop)) {
        hits[shop.name] = {account: account.name, location: shop.name};
      }
    }
  }
  const matches = Object.values(hits);
  if (matches.length !== 1) throw new Error(SALON.label + ' の一致は' + matches.length +
    '件。店名・住所・公式サイト・管理権限を確認してください。アクセス拒否 ' + denied + '件。');
  return matches[0];
}

function postsUrl_(target) {
  if (!target || !/^accounts\/[0-9]+$/.test(target.account) || !/^locations\/[0-9]+$/.test(target.location))
    throw new Error('投稿先が未確認です。');
  return POST_API + target.account + '/' + target.location + '/localPosts';
}

function verifyTarget_(target) {
  postsUrl_(target);
  const shop = request_(LOCATION_API + target.location + '?readMask=' + MASK, true);
  if (shop.name !== target.location || !isSalon_(shop)) throw new Error('店舗の照合に失敗しました。送信していません。');
}

// A partial response can hide an existing or pending post. Never send on a failed scan.
function recentPosts_(target) {
  const base = postsUrl_(target) + '?pageSize=100&fields=nextPageToken,localPosts(name,state,summary,callToAction,media(sourceUrl))';
  const posts = [];
  const tokens = new Set();
  const names = new Set();
  let token = '';
  for (let page = 0; page < 100; page++) {
    const data = request_(base + (token ? '&pageToken=' + encodeURIComponent(token) : ''), true);
    if (!data || typeof data !== 'object' || Array.isArray(data) ||
        (data.localPosts !== undefined && !Array.isArray(data.localPosts)) ||
        (data.nextPageToken !== undefined && typeof data.nextPageToken !== 'string')) {
      throw new Error('Google投稿一覧の形式を確認できません。');
    }
    for (const post of data.localPosts || []) {
      receipt_(target, post);
      if (names.has(post.name)) continue;
      names.add(post.name);
      posts.push(post);
    }
    token = data.nextPageToken;
    if (!token) return posts;
    if (tokens.has(token)) break;
    tokens.add(token);
  }
  throw new Error('Google投稿一覧を最後まで照合できないため停止しました。');
}

function feed_() {
  const data = request_(FEED + '?ts=' + Date.now(), false);
  if (!data || data.site !== SITE || data.version !== 1 || data.overflow !== false ||
      !Number.isSafeInteger(data.time) || Math.abs(data.time - now_()) > 120 ||
      !Array.isArray(data.items) || data.items.length > 100) {
    throw new Error('配信元・時刻・件数を確認できません。キャッシュ、7日以内の件数を確認してください。');
  }
  const seen = new Set();
  for (const item of data.items) {
    if (!item || item.category !== 'guest' || !Number.isSafeInteger(item.id) || item.id < 1 ||
        seen.has(item.id) || !Number.isSafeInteger(item.published) || item.published > data.time ||
        item.published <= data.time - 7 * DAY || typeof item.title !== 'string' ||
        typeof item.description !== 'string' || (item.image !== null && typeof item.image !== 'string'))
      throw new Error('GUESTの配信内容を確認できません。');
    seen.add(item.id);
  }
  return data;
}

function photo_(url) {
  const m = /^https:\/\/(?:www\.)?([a-z0-9.-]+)\/wp-content\/uploads\/((?:[\w.%-]+\/)*[\w.%-]+\.(?:jpe?g|png))$/i.exec(url || '');
  if (!m || m[1].toLowerCase() !== SITE || url.length > 1500 || /\.\.|%(?:2[ef]|5c|25|00|0a|0d)/i.test(m[2])) return false;
  try {
    const decoded = decodeURIComponent(m[2]);
    return decoded.split('/').every(part => /^[\p{L}\p{N}_-][\p{L}\p{N}\p{M}_.＆-]*$/u.test(part));
  } catch (_) { return false; }
}

function plain_(value) {
  return value.replace(/<[^>]*>/g, '').replace(/[\u200b-\u200f\ufeff]/g, '').split(/\r?\n/)
    .map(line => line.trim()).filter(line => line &&
      !/(?:https?:|www\.|@|(?:\+81|0)(?:[\s()ー.−–—-]*[0-9]){9,})/i.test(line.normalize('NFKC'))).join('\n');
}

function payload_(item) {
  const heading = plain_(item.title);
  const desc = plain_(item.description);
  if (!photo_(item.image) || (!heading && !desc)) return null;
  const text = [...new Set([heading,desc].filter(Boolean))].join('\n\n');
  const chars = Array.from(text);
  return {languageCode: 'ja', topicType: 'STANDARD',
    summary: chars.length > 600 ? chars.slice(0,599).join('') + '…' : text,
    media: [{mediaFormat: 'PHOTO', sourceUrl: item.image}],
    callToAction: {actionType: 'LEARN_MORE', url: LINK + item.id}};
}

// No post content or access token in the journal. Entries outlive the public feed.
function receipt_(target, post) {
  const prefix = postsUrl_(target).slice(POST_API.length) + '/';
  if (!post || typeof post.name !== 'string' || !post.name.startsWith(prefix)
      || !/^[\w-]+$/.test(post.name.slice(prefix.length))) throw new Error('投稿結果のIDが不正です。');
  return {name: post.name, status: ['LIVE','PROCESSING','REJECTED'].includes(post.state) ? post.state : 'UNKNOWN', at: now_()};
}
function entries_() {
  const p = props_().getProperties();
  const out = {};
  for (const key of Object.keys(p)) {
    if (!key.startsWith(KEY + 'post:')) continue;
    const record = JSON.parse(p[key]);
    if (record.at < now_() - 14 * DAY) props_().deleteProperty(key);
    else out[key.slice((KEY + 'post:').length)] = record;
  }
  return out;
}
// Track the same article even if the protocol, query order or tracking arguments changed.
function guestId_(post) {
  const url = String((post.callToAction || {}).url || '');
  const link = /^https?:\/\/(?:www\.)?(?:fascina|twelor)\.jp\/gallery_guest_nail\/list\/?\?([^#]+)/i.exec(url);
  if (!link) return '';
  for (const pair of link[1].split('&')) {
    const m = /^gbp_guest=(\d+)$/.exec(decodeURIComponent(pair));
    if (m) return String(Number(m[1]));
  }
  return '';
}
function sameLink_(posts, id) {
  return posts.find(p => guestId_(p) === String(id));
}
function similar_(posts, body) {
  const norm = text => String(text || '').normalize('NFKC').replace(/\s/g, '').toLowerCase();
  const photo = url => {
    try { return decodeURIComponent(String(url || '').split(/[?#]/)[0]).replace(/^http:\/\/(www\.)?/i,'https://').replace(/^https:\/\/www\./i,'https://').normalize('NFC'); }
    catch (_) { return ''; }
  };
  const src = photo(body.media[0].sourceUrl);
  return posts.some(p => (norm(p.summary) && norm(p.summary) === norm(body.summary)) ||
    (src && (p.media || []).some(m => photo(m.sourceUrl) === src)));
}

function runningTarget_() {
  const run = state_('run');
  const target = state_('target');
  if (!run || !target || run.location !== target.location || run.account !== target.account || !Number.isSafeInteger(run.after))
    throw new Error('照合済み店舗または稼働設定を確認できません。');
  verifyTarget_(target);
  return target;
}

// Caller owns the script lock. A timeout, unknown result or rejection is never replayed.
function sendOnce_(target, item, posts) {
  const key = 'post:' + item.id;
  const journal = state_(key);
  if (journal && !['INVALID','READY'].includes(journal.status)) return 'SKIP';
  const old = sameLink_(posts, item.id);
  if (old) {
    store_(key, receipt_(target, old));
    return 'EXISTS';
  }
  const fresh = feed_().items.find(x => x.id === item.id && x.published === item.published);
  const body = fresh && payload_(fresh);
  if (!body) return 'SKIP';
  if (similar_(posts, body)) {
    store_(key, {status:'REVIEW', at:now_()});
    console.log(SITE + ' GUEST #' + item.id + ' 類似投稿のため保留');
    return 'REVIEW';
  }
  store_(key, {status:'CHECK', at:now_()});
  try {
    const post = request_(postsUrl_(target), true, body);
    const receipt = receipt_(target, post);
    store_(key, receipt);
    posts.push(Object.assign({}, body, post));
    console.log(SITE + ' GUEST #' + item.id + ' ' + receipt.status);
    return receipt.status;
  } catch (e) {
    const message = /^(Google HTTP [0-9]{3}|Google 通信エラー)$/.test(e.message) ? e.message : '結果不明';
    if (message === 'Google HTTP 400') store_(key, {status:'HTTP400', at:now_()});
    throw new Error(SITE + ' #' + item.id + ' ' + message + '。自動再送せず停止。reviewStatus で照合してください。');
  }
}

// Read only. Count all Google matches including pending/rejected posts.
function auditGuest() {
  locked_(() => {
    const target = runningTarget_();
    const run = state_('run');
    const triggers = ScriptApp.getProjectTriggers().filter(t => t.getHandlerFunction() === 'pollGuest');
    const items = feed_().items.filter(x => x.published > run.after);
    const posts = recentPosts_(target);
    const counts = {};
    const groups = {};
    let duplicates = 0;
    for (const item of items) {
      const matches = posts.filter(p => guestId_(p) === String(item.id));
      if (matches.length > 1) duplicates++;
      const body = payload_(item);
      const row = state_('post:' + item.id);
      const state = matches.length ? receipt_(target, matches[0]).status :
        (body && similar_(posts, body) ? 'REVIEW' : (row ? row.status : 'NEW'));
      const key = (matches.length ? 'GBP-' : 'LOCAL-') + state;
      counts[key] = (counts[key] || 0) + 1;
      (groups[key] || (groups[key] = [])).push(item.id);
    }
    console.log(SITE + ' AUDIT trigger=' + triggers.length + ' uid=' +
      triggers.some(t => String(t.getUniqueId()) === run.uid) + ' feed=' + items.length +
      ' valid=' + items.filter(payload_).length + ' google=' + posts.length + ' duplicates=' + duplicates +
      ' ' + JSON.stringify(counts));
    console.log('GROUPS ' + JSON.stringify(groups));
  });
}

function checkSetup() {
  locked_(() => {
    const data = feed_();
    const target = findTarget_();
    verifyTarget_(target);
    recentPosts_(target);
    const old = state_('target');
    if (old && (old.location !== target.location || old.account !== target.account))
      throw new Error('以前確認した店舗または管理アカウントと異なります。設定は変更しません。');
    store_('target', target);
    console.log(SALON.label + ' / ' + SITE + ' / 店舗ID末尾 ' + target.location.slice(-4)
      + ' / 直近7日のGUEST ' + data.items.length + '件 / Google読取OK・投稿なし');
  });
}

// Run manually once after approving automatic posting of new public GUEST designs.
function startAutoPost() {
  locked_(() => {
    if (state_('run')) throw new Error('既に開始済みです。二重起動しません。');
    const target = state_('target');
    if (!target) throw new Error('先に checkSetup を実行してください。');
    verifyTarget_(target);
    recentPosts_(target);
    const data = feed_();
    const trigger = ScriptApp.newTrigger('pollGuest').timeBased().everyMinutes(5).create();
    try {
      store_('run', {after: data.time, uid: String(trigger.getUniqueId()), location: target.location, account: target.account});
    } catch (err) { ScriptApp.deleteTrigger(trigger); throw err; }
    console.log(SALON.label + ' 自動投稿を開始。開始秒以前のギャラリーは除外します。');
  });
}

function stopAutoPost() {
  locked_(() => {
    props_().deleteProperty(KEY + 'run');
    for (const trigger of ScriptApp.getProjectTriggers()) {
      if (trigger.getHandlerFunction() === 'pollGuest') ScriptApp.deleteTrigger(trigger);
    }
    console.log('停止しました。既存のGoogle投稿は変更しません。');
  });
}

function pollGuest(event) {
  locked_(() => {
    const run = state_('run');
    if (!run || !event || String(event.triggerUid) !== run.uid) return;
    const target = state_('target');
    if (!target || run.location !== target.location || run.account !== target.account || !Number.isSafeInteger(run.after))
      throw new Error('照合済み店舗が変更されています。');
    const data = feed_();
    const journal = entries_();
    const waiting = data.items.filter(x => x.published > run.after &&
        (!journal[x.id] || ['INVALID','READY'].includes(journal[x.id].status)))
      .sort((a,b) => a.published - b.published || a.id - b.id);
    if (!waiting.length) return;
    const ready = [];
    const warnings = [];
    for (const item of waiting) {
      if (payload_(item)) ready.push(item);
      else if (!journal[item.id]) {
        store_('post:' + item.id, {status:'INVALID', at:now_()});
        warnings.push('#' + item.id + ' 画像または本文を確認してください。');
      }
    }
    if (ready.length) {
      verifyTarget_(target);
      const posts = recentPosts_(target);
      for (const item of ready.slice(0, 5)) {
        const status = sendOnce_(target, item, posts);
        if (['REJECTED','UNKNOWN','REVIEW'].includes(status)) {
          warnings.push('#' + item.id + ' ' + status + '。確認が必要です。');
          break;
        }
      }
    }
    if (warnings.length) throw new Error(warnings.join(' / '));
  });
}

// Read-only at Google. Never creates, edits or deletes a Google post.
function reviewStatus() {
  locked_(() => {
    const target = state_('target');
    verifyTarget_(target);
    const recent = recentPosts_(target);
    const journal = entries_();
    console.log(SALON.label + (state_('run') ? ' 稼働設定あり' : ' 停止中') + ' / 直近14日 ' + Object.keys(journal).length + '件');
    for (const id of Object.keys(journal)) {
      const found = sameLink_(recent, id);
      if (found) {
        journal[id] = receipt_(target, found);
        store_('post:' + id, journal[id]);
      }
      console.log('#' + id + ' ' + journal[id].status + (found ? '（Googleで確認）' : '（前回の記録）'));
    }
  });
}

// Only approved field names and error codes. Never log text, URLs or credentials.
function postFailureCodes_(response) {
  try {
    const err = JSON.parse(response.getContentText('UTF-8')).error;
    const parts = new Set();
    const code = x => {
      if ((typeof x === 'string' || Number.isInteger(x)) && /^(?:\d{1,4}|INVALID_ARGUMENT|FAILED_PRECONDITION|RESOURCE_EXHAUSTED|INVALID_VALUE|INVALID_CHARACTERS|MISSING_VALUE|MISSING_DEPENDENT_FIELD|VALUE_OUTSIDE_ALLOWED_RANGE|UNSUPPORTED_VALUE|PHOTO_FETCH_FAILED|PHOTO_UPLOAD_FAILED|LOCATION_DISABLED_FOR_LOCAL_POST_API|PERMISSION_DENIED|NOT_FOUND|DUPLICATE|ALREADY_EXISTS|INTERNAL|UNAVAILABLE|UNAUTHENTICATED|STALE_DATA|OPERATION_EXECUTION_ERROR|OPERATION_UNSUPPORTED_UNDER_ACCOUNT_CONDITION|TOO_MANY_ITEMS|RATE_LIMIT_EXCEEDED)$/.test(x)) parts.add('code=' + x);
    };
    const field = x => {
      if (typeof x === 'string' && /^(?:local_?post\.)?(?:media(?:\[\d{1,2}\])?(?:\.(?:media_?format|source_?url))?|summary|language_?code|topic_?type|parent|location|call_?to_?action(?:\.(?:action_?type|url))?)$/i.test(x)) parts.add('field=' + x);
    };
    const inspect = item => {
      if (!item || typeof item !== 'object') return;
      field(item.field); field(item.location); code(item.code); code(item.reason);
      for (const msg of [item.message, item.description]) {
        if (typeof msg !== 'string') continue;
        if (/media[ _-]?format/i.test(msg)) parts.add('field=mediaFormat');
        if (/source[ _-]?url/i.test(msg)) parts.add('field=sourceUrl');
      }
    };
    code(err.status); inspect(err);
    for (const d of [].concat(err.details || [], err.errors || [])) {
      inspect(d);
      if (d) [].concat(d.errorDetails || [], d.fieldViolations || [], d.errors || []).forEach(inspect);
    }
    return [...parts].slice(0, 10).join(' ') || 'NO_FIELD';
  } catch (_) { return 'NO_FIELD'; }
}
