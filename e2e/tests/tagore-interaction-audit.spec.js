const { test, expect } = require('@playwright/test');

const roles = ['owner', 'principal', 'branch-admin', 'coordinator', 'teacher', 'parent', 'student', 'accounts', 'fee-editor', 'cashier'];
const baseDir = 'benchmark-output/tagore-interaction-audit';

async function signInFixture(page, role) {
  await page.goto('/__e2e/session/' + role, { waitUntil: 'domcontentloaded', timeout: 20000 });
  await expect(page).toHaveURL(/\/tagore\/dashboard/);
}

function slug(value) {
  return String(value || 'unnamed').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60) || 'unnamed';
}

async function inspectPage(page, role, index, findings, viewportName) {
  const pathname = new URL(page.url()).pathname;
  const name = role + '-' + viewportName + '-' + String(index).padStart(4, '0') + '-' + slug(pathname);
  const body = await page.locator('body').innerText().catch(() => '');
  if (!body.trim()) findings.push({ role, pathname, type: 'empty-page' });
  if (/server error|whoops|internal server error|(?:unhandled|uncaught) exception|exception (?:thrown|occurred)|stack trace/i.test(body)) findings.push({ role, pathname, type: 'server-error-visible' });
  const geometry = await page.evaluate(() => ({
    viewportWidth: innerWidth,
    documentWidth: document.documentElement.scrollWidth,
    overflowElements: [...document.querySelectorAll('body *')].map(el => {
      const r = el.getBoundingClientRect();
      const style = getComputedStyle(el);
      const isHorizontalScroller = ['auto','scroll'].includes(style.overflowX) && el.scrollWidth > el.clientWidth + 2;
      let ancestor = el.parentElement;
      let insideHorizontalScroller = false;
      while (ancestor && ancestor !== document.body) {
        const ancestorStyle = getComputedStyle(ancestor);
        if (['auto','scroll'].includes(ancestorStyle.overflowX) && ancestor.scrollWidth > ancestor.clientWidth + 2) {
          insideHorizontalScroller = true;
          break;
        }
        ancestor = ancestor.parentElement;
      }
      return {tag:el.tagName.toLowerCase(),id:el.id||'',className:typeof el.className==='string'?el.className.slice(0,120):'',left:Math.round(r.left*100)/100,right:Math.round(r.right*100)/100,width:Math.round(r.width*100)/100,scrollWidth:el.scrollWidth,clientWidth:el.clientWidth,overflowX:style.overflowX,display:style.display,position:style.position,isHorizontalScroller,insideHorizontalScroller};
    }).filter(el => (!el.insideHorizontalScroller && el.right > innerWidth + 1) || (!el.insideHorizontalScroller && !el.isHorizontalScroller && el.scrollWidth > el.clientWidth + 2)).slice(0,30),
    title: document.title,
    headings: [...document.querySelectorAll('h1,h2,h3,h4')].map(el => ({level:el.tagName.toLowerCase(),text:(el.innerText||'').trim()})).filter(x=>x.text),
    navigation: [...document.querySelectorAll('nav,aside,[role=navigation]')].map(el=>(el.innerText||'').replace(/\s+/g,' ').trim().slice(0,1600)).filter(Boolean),
    tables: [...document.querySelectorAll('table')].map(table=>({headers:[...table.querySelectorAll('thead th,thead td')].map(el=>(el.innerText||'').trim()).filter(Boolean),rowCount:table.querySelectorAll('tbody tr').length})),
    forms: [...document.querySelectorAll('form')].map(form=>({method:(form.method||'get').toUpperCase(),action:form.getAttribute('action')||location.pathname,fields:[...form.querySelectorAll('input,select,textarea,button')].map(el=>({tag:el.tagName.toLowerCase(),type:el.type||null,name:el.name||null,id:el.id||null,label:el.labels?.length?[...el.labels].map(l=>(l.innerText||'').trim()).join(' '):(el.getAttribute('aria-label')||el.placeholder||el.innerText||'').trim(),required:!!el.required,disabled:!!el.disabled}))})),
    bodyText: (document.body.innerText || '').replace(/\s+/g,' ').trim().slice(0,12000),
    visibleControls: [...document.querySelectorAll('button, input, select, textarea, [role="button"], a[href]')]
      .filter(el => {
        const r = el.getBoundingClientRect();
        const s = getComputedStyle(el);
        return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.display !== 'none';
      }).map((el, index) => ({
        index,
        tag: el.tagName.toLowerCase(),
        type: (el.getAttribute('type') || '').toLowerCase(),
        role: el.getAttribute('role') || '',
        text: (el.innerText || el.getAttribute('aria-label') || el.getAttribute('title') || el.getAttribute('placeholder') || '').trim().slice(0, 100),
        disabled: !!el.disabled,
        href: el.tagName.toLowerCase() === 'a' ? el.getAttribute('href') : null,
        name: el.getAttribute('name') || '',
        id: el.id || '',
        form: !!el.closest('form')
      }))
  }));
  if (geometry.documentWidth > geometry.viewportWidth + 2) {
    findings.push({ role, pathname, type: 'horizontal-overflow', viewport: geometry.viewportWidth, document: geometry.documentWidth, elements: geometry.overflowElements });
  }
  const screenshot = baseDir + '/' + name + '.jpg';
  await page.screenshot({ path: screenshot, fullPage: true, type: 'jpeg', quality: 52, animations: 'disabled' });
  return { role, pathname, title: geometry.title, viewport: {width: geometry.viewportWidth, documentWidth: geometry.documentWidth}, headings: geometry.headings, navigation: geometry.navigation, tables: geometry.tables, forms: geometry.forms, bodyText: geometry.bodyText, controls: geometry.visibleControls, screenshot };
}

test.describe('Full page-by-page interaction inventory (disposable CI data)', () => {
  for (const role of roles) {
    test(role + ' — screenshot every concrete authenticated HTML route and inventory every visible control', async ({ page }, testInfo) => {
      test.setTimeout(25 * 60 * 1000);
      await require('fs').promises.mkdir(baseDir, { recursive: true });
      const findings = [];
      const pageInventory = [];
      const visited = new Set();
      // Shared sidebar and breadcrumb links repeat on nearly every route. Probe each
      // distinct destination once per role/viewport instead of re-requesting the same
      // endpoints for every page in the route sweep.
      const probedTargets = new Set();
      const consoleErrors = [];
      const failedResponses = [];
      const expectedAccessDenials = [];
      const expectedUnavailableIntegrations = [];
      const searchInteractions = [];
      page.on('console', msg => {
        if (msg.type() !== 'error') return;
        const message = msg.text();
        // Chromium emits generic console errors for failed HTTP resources; retain genuine JS/runtime errors here.
        // HTTP failures are assessed separately from response events below.
        if (/Failed to load resource: the server responded with a status of (?:403|404|503) \((?:Forbidden|Not Found|Service Unavailable)\)/i.test(message)) return;
        consoleErrors.push(message);
      });
      page.on('response', response => {
        const pathname = new URL(response.url()).pathname;
        // CCTV is an optional integration. In the disposable test environment its documented
        // unconfigured state is HTTP 503; every other 5xx remains a hard failure.
        if (pathname === '/tagore/platform/cctv/status' && response.status() === 503) {
          expectedUnavailableIntegrations.push({ status: response.status(), url: response.url() });
          return;
        }
        if (response.status() >= 500) failedResponses.push({ status: response.status(), url: response.url() });
      });

      await signInFixture(page, role);
      const manifestResponse = await page.request.get('/__e2e/routes-with-details', { timeout: 20000 });
      expect(manifestResponse.ok(), 'authenticated route manifest must load').toBeTruthy();
      const routes = await manifestResponse.json();
      const paths = [...new Set([
        '/tagore/dashboard',
        ...routes.map(route => new URL(route.uri, page.url()).pathname + new URL(route.uri, page.url()).search)
      ])].filter(path => path.startsWith('/tagore/') && !/[{}]/.test(path));

      for (const path of paths) {
        // Attachment endpoints are not HTML pages: validate their HTTP contract
        // through the request context rather than navigating the browser document.
        const downloadContracts = {
          '/tagore/olympiad/question-template': {
            contentType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            allowedRoles: ['owner', 'principal', 'coordinator', 'teacher'],
          },
          '/tagore/cashier/export': { contentType: 'text/csv', allowedRoles: ['owner', 'principal', 'accounts', 'cashier'] },
          '/tagore/parity-workflows/finance/tally-export': {
            contentType: 'text/csv',
            allowedRoles: ['owner', 'accounts'],
          },
        };
        if (/^\/tagore\/cbt\/exams\/\d+\/analytics\/export$/.test(path)) {
          downloadContracts[path] = {
            contentType: 'text/csv',
            allowedRoles: ['owner', 'principal', 'branch-admin', 'coordinator', 'teacher'],
          };
        }
        if (/^\/tagore\/reports\/\d+\/export$/.test(path)) {
          // Saved-report exports default to CSV; exercise the real attachment contract.
          downloadContracts[path] = {
            contentType: 'text/csv',
            allowedRoles: ['owner', 'principal', 'branch-admin', 'coordinator', 'accounts'],
          };
        }
        if (Object.prototype.hasOwnProperty.call(downloadContracts, path)) {
          const contract = downloadContracts[path];
          let downloadError = null;
          const downloadResponse = await page.request.get(path, { timeout: 20000 })
            .catch(error => { downloadError = error.message; return null; });
          if (!downloadResponse) {
            findings.push({ role, path, type: 'download-request-failed', error: downloadError });
            continue;
          }
          // The route manifest is shared across roles. A 403 is the correct result
          // for a role that is intentionally not authorized to export finance data.
          if (contract.allowedRoles && !contract.allowedRoles.includes(role)) {
            if (downloadResponse.status() !== 403) {
              findings.push({ role, path, type: 'download-authorization-invalid', status: downloadResponse.status() });
            }
            continue;
          }
          const contentType = downloadResponse.headers()['content-type'] || '';
          const disposition = downloadResponse.headers()['content-disposition'] || '';
          if (downloadResponse.status() >= 400 || !contentType.includes(contract.contentType) || !disposition.includes('attachment')) {
            findings.push({ role, path, type: 'download-contract-invalid', status: downloadResponse.status(), contentType, disposition });
          }
          continue;
        }
        if (visited.has(path)) continue;
        visited.add(path);

        // Fee due slips and receipts are real PDF downloads, not HTML screens. They
        // intentionally write audit events; verify their response contract directly.
        if (/^\/tagore\/(?:fees\/obligations\/\d+\/due-slip|accounts\/fees\/payment\/\d+\/receipt)$/.test(path)) {
          const pdfResponse = await page.request.get(path, { timeout: 20000 }).catch(() => null);
          const pdfStatus = pdfResponse?.status() || 0;
          if ([401, 403].includes(pdfStatus)) {
            expectedAccessDenials.push({ path, status: pdfStatus });
            continue;
          }
          const pdfType = pdfResponse?.headers()['content-type'] || '';
          const pdfDisposition = pdfResponse?.headers()['content-disposition'] || '';
          if (!pdfResponse || pdfStatus !== 200 || !pdfType.includes('application/pdf') || !pdfDisposition.includes('attachment')) {
            findings.push({ role, path, type: 'fee-pdf-contract-invalid', status: pdfStatus, contentType: pdfType, disposition: pdfDisposition });
          }
          continue;
        }

        // Document version history is a JSON endpoint. Check its own contract
        // instead of rendering JSON as if it were an HTML detail page.
        if (/^\/tagore\/documents\/\d+\/versions$/.test(path)) {
          const versionsResponse = await page.request.get(path, { timeout: 20000 }).catch(() => null);
          const versionsStatus = versionsResponse?.status() || 0;
          if ([401, 403, 404].includes(versionsStatus)) {
            expectedAccessDenials.push({ path, status: versionsStatus });
            continue;
          }
          const versionsType = versionsResponse?.headers()['content-type'] || '';
          const versionsPayload = await versionsResponse?.json().catch(() => null);
          if (!versionsResponse || versionsStatus !== 200 || !versionsType.includes('application/json')
            || !versionsPayload || !Array.isArray(versionsPayload.versions) || !Number.isInteger(Number(versionsPayload.document_id))) {
            findings.push({ role, path, type: 'document-version-api-contract-invalid', status: versionsStatus, contentType: versionsType });
          }
          continue;
        }

        // API endpoints are authenticated routes too, but Chromium may treat a JSON
        // document navigation as a download. Verify the API contract directly instead.
        if (path.startsWith('/tagore/api/')) {
          let apiRequestError = null;
          const apiResponse = await page.request.get(path, { timeout: 20000 }).catch(error => { apiRequestError = error.message; return null; });
          if (!apiResponse) {
            findings.push({ role, path, type: 'api-request-failed', error: apiRequestError });
            continue;
          }
          if ([401, 403].includes(apiResponse.status())) {
            expectedAccessDenials.push({ path, status: apiResponse.status() });
            continue;
          }
          if (apiResponse.status() >= 400) {
            findings.push({ role, path, type: 'api-http-failed', status: apiResponse.status() });
            continue;
          }
          const apiType = apiResponse.headers()['content-type'] || '';
          if (!apiType.includes('application/json')) {
            findings.push({ role, path, type: 'api-content-type-invalid', contentType: apiType });
            continue;
          }
          const payload = await apiResponse.json().catch(() => null);
          if (!payload || payload.success !== true || !payload.data) {
            findings.push({ role, path, type: 'api-payload-invalid' });
          }
          continue;
        }

        let navigationError = null;
        const response = await page.goto(path, { waitUntil: 'domcontentloaded', timeout: 20000 }).catch(error => { navigationError = error.message; return null; });
        if (!response) {
          findings.push({ role, path, type: 'navigation-failed', error: navigationError });
          continue;
        }
        if ([401, 403].includes(response.status())) {
          // The route manifest intentionally lists routes across roles. A 401/403 on a route
          // the current role is not allowed to use is expected and is tracked separately.
          expectedAccessDenials.push({ path, status: response.status() });
          continue;
        }
        if (response.status() === 404) {
          findings.push({ role, path, type: 'route-not-found', status: response.status() });
          continue;
        }
        const expectedCctvUnavailable = path === '/tagore/platform/cctv/status' && response.status() === 503;
        if (response.status() >= 500 && !expectedCctvUnavailable) {
          findings.push({ role, path, type: 'unexpected-http-status', status: response.status() });
          continue;
        }
        const record = await inspectPage(page, role, pageInventory.length, findings, testInfo.project.name);
        pageInventory.push(record);

        // Probe only safe, non-submitting controls. Destructive actions, payment/fee/attendance
        // submissions, delete buttons and form submits are never fired by this inventory pass;
        // those require dedicated workflow assertions with known synthetic fixtures.
        const safeIndexes = record.controls.filter(control => {
          const text = (control.text + ' ' + control.name + ' ' + control.id).toLowerCase();
          const isLink = control.tag === 'a' && !!control.href;
          const isNonSubmitButton = ['button', '[role="button"]'].includes(control.tag) &&
            control.type !== 'submit' && control.type !== 'reset' && !control.form;
          // Starting/resuming a timed CBT exam consumes a real attempt and mutates candidate state.
          // Those controls are covered by dedicated fixture-backed CBT acceptance tests, never by
          // the generic read-only interaction inventory.
          const destructive = /delete|remove|destroy|pay|payment|fee|reconcile|submit|save|create|update|approve|reject|admit|promote|attendance|logout|sign out|start|resume|begin|attempt|launch|continue exam|open exam|mark for review/i.test(text);
          return !control.disabled && !destructive && (isLink || isNonSubmitButton);
        });

        // Record controls on every page; exercise safe links and standalone buttons in isolated
        // navigations, then return to the route. This avoids sharing mutated UI state across probes.
        const linkProbes = safeIndexes
          .filter(control => control.tag === 'a' && control.href)
          .map(control => ({ control, target: new URL(control.href, page.url()) }))
          .filter(item => item.target.origin === new URL(page.url()).origin && item.target.pathname.startsWith('/tagore/'))
          .filter(item => {
            const target = item.target.pathname + item.target.search;
            if (probedTargets.has(target)) return false;
            probedTargets.add(target);
            return true;
          });
        // Keep the disposable PHP server responsive while still probing every safe link.
        // An unbounded Promise.all across hundreds of links starves browser navigations and
        // unrelated API checks, creating false navigation timeouts in the acceptance suite.
        const probeResults = [];
        const probeConcurrency = 4;
        for (let probeIndex = 0; probeIndex < linkProbes.length; probeIndex += probeConcurrency) {
          const batch = linkProbes.slice(probeIndex, probeIndex + probeConcurrency);
          const batchResults = await Promise.all(batch.map(async item => ({
            ...item,
            response: await page.request.get(item.target.href, { timeout: 12000 }).catch(() => null)
          })));
          probeResults.push(...batchResults);
        }
        for (const item of probeResults) {
          const status = item.response?.status() || 0;
          const expectedCctvUnavailable = item.target.pathname === '/tagore/platform/cctv/status' && status === 503;
          // The attendance-correction review queue is intentionally restricted to
          // Owner/Principal/Coordinator. A stale or role-neutral route manifest can
          // still surface its URL during the teacher sweep; record the 403 as an
          // expected permission boundary rather than treating it as a broken page.
          const expectedTeacherAttendanceDenial =
            role === 'teacher' && item.target.pathname === '/tagore/attendance/corrections' && status === 403;
          if (expectedTeacherAttendanceDenial) {
            expectedAccessDenials.push({ role, path, target: item.target.pathname, status, reason: 'manager-only attendance correction review' });
            continue;
          }
          if (!item.response || [401, 403, 404].includes(status) || (status >= 500 && !expectedCctvUnavailable)) {
            findings.push({ role, path, type: 'link-target-failed', control: item.control.text, target: item.target.pathname, status });
          }
        }

        // Exercise safe standalone buttons in place; reload only if the control navigates.
        for (const control of safeIndexes.filter(item => item.tag !== 'a')) {
          const locator = page.locator('button:not([type="submit"]):not([type="reset"]), [role="button"]').filter({ hasText: control.text || '__no_text__' }).first();
          if (!control.text || !(await locator.count().catch(() => 0))) continue;
          const originalPath = new URL(page.url()).pathname;
          const clickError = await locator.click({ timeout: 1500, noWaitAfter: true }).then(() => null).catch(error => error.message);
          if (clickError) findings.push({ role, path, type: 'safe-button-click-failed', control: control.text, error: clickError.slice(0, 180) });
          if (new URL(page.url()).pathname !== originalPath) {
            await page.goto(path, { waitUntil: 'domcontentloaded', timeout: 20000 }).catch(() => null);
          }
        }

        // Exercise every visible GET-form search box with a harmless no-match query.
        // GET search/filter forms are read-only; no POST/PUT/PATCH/DELETE forms are submitted here.
        const searchInputSelector = [
          'form:not([method]) input[type="search"]:not([disabled])',
          'form:not([method]) input[name="q"]:not([type="hidden"]):not([disabled])',
          'form:not([method]) input[name*="search" i]:not([type="hidden"]):not([disabled])',
          'form:not([method]) input[placeholder*="search" i]:not([type="hidden"]):not([disabled])',
          'form:not([method]) input[placeholder*="filter" i]:not([type="hidden"]):not([disabled])',
          'form[method="get" i] input[type="search"]:not([disabled])',
          'form[method="get" i] input[name="q"]:not([type="hidden"]):not([disabled])',
          'form[method="get" i] input[name*="search" i]:not([type="hidden"]):not([disabled])',
          'form[method="get" i] input[placeholder*="search" i]:not([type="hidden"]):not([disabled])',
          'form[method="get" i] input[placeholder*="filter" i]:not([type="hidden"]):not([disabled])'
        ].join(', ');
        const searchCount = await page.locator(searchInputSelector).count();
        for (let searchIndex = 0; searchIndex < searchCount; searchIndex++) {
          const candidates = page.locator(searchInputSelector);
          const input = candidates.nth(searchIndex);
          if (!(await input.isVisible().catch(() => false))) continue;
          const type = (await input.getAttribute('type') || 'text').toLowerCase();
          const name = (await input.getAttribute('name') || '').toLowerCase();
          const placeholder = (await input.getAttribute('placeholder') || '').toLowerCase();
          if (!(type === 'search' || name === 'q' || name.includes('search') || placeholder.includes('search') || placeholder.includes('filter'))) continue;
          await input.fill('tagore-acceptance-no-match').catch(() => null);
          const navigationPromise = page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 8000 }).catch(() => null);
          await input.press('Enter').catch(() => null);
          const searchResponse = await navigationPromise;
          const status = searchResponse ? searchResponse.status() : 0;
          const redirectedToLogin = new URL(page.url()).pathname.endsWith('/login');
          const pass = !!searchResponse && status < 400 && !redirectedToLogin;
          searchInteractions.push({ role, path, input: name || placeholder || type, status, navigated: !!searchResponse, redirectedToLogin, pass });
          if (!pass) findings.push({ role, path, type: 'search-submit-failed', input: name || placeholder || type, status, redirectedToLogin });
        }
      }

      const report = { role, viewport: testInfo.project.name, routesVisited: visited.size, htmlPagesScreenshotted: pageInventory.length, pages: pageInventory, expectedAccessDenials, expectedUnavailableIntegrations, searchInteractions, findings, consoleErrors, failedResponses };
      await require('fs').promises.mkdir(baseDir, { recursive: true });
      await require('fs').promises.writeFile(baseDir + '/' + role + '-' + testInfo.project.name + '-inventory.json', JSON.stringify(report, null, 2));
      console.log(JSON.stringify({ audit: 'tagore-page-inventory', role, viewport: testInfo.project.name, routesVisited: report.routesVisited, htmlPagesScreenshotted: report.htmlPagesScreenshotted, accessDenials: report.expectedAccessDenials.length, searchInteractions: report.searchInteractions.length, findings: report.findings.length, consoleErrors: report.consoleErrors.length, failedResponses: report.failedResponses.length }));
      expect(failedResponses, role + ' 5xx responses during route sweep').toEqual([]);
      expect(consoleErrors, role + ' browser console errors during route sweep').toEqual([]);
      expect(findings, role + ' page/control interaction findings').toEqual([]);
      expect(pageInventory.length, role + ' should render at least one HTML page').toBeGreaterThan(0);
    });
  }
});
