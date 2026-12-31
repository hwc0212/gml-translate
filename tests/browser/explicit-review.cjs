// Replay the disposable database fixture in offline Chromium. No live browser session.
const {chromium} = require('playwright');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const [fixture, js, out, mode = 'candidate', wpCSS] = process.argv.slice(2);
const legacy = mode === 'baseline';
const payload = fs.readFileSync(fixture, 'utf8').match(/^FIXTURE (.+)$/m);
const {html, i18n, candidate} = JSON.parse(Buffer.from(payload[1], 'base64'));
const draft = 'Veuillez choisir un filtre de rechange compatible.';
const report = {mode, tests: [], errors: [], outbound: 0};
const check = (v, label) => { assert.ok(v, label); report.tests.push(label); };
(async function () {
    const browser = await chromium.launch({executablePath:process.env.CHROME_BIN || undefined, args:[
        '--disable-background-networking','--disable-component-update','--host-resolver-rules=MAP * ~NOTFOUND'
    ]});
    try {
        report.browser = browser.version();
        const page = await browser.newPage({viewport:{width:1220,height:760}, offline:true});
        page.on('pageerror', error => report.errors.push(error.message));
        await page.route('**/*', route => { report.outbound++; return route.abort(); });
        await page.setContent('<!doctype html><body class="wp-admin wp-core-ui"><div class="wrap">' + html + '</div></body>');
        if (wpCSS) await page.addStyleTag({path:wpCSS});
        const styles = path.resolve(path.dirname(js),'../css/page-workflow.css');
        if (fs.existsSync(styles)) await page.addStyleTag({path:styles});
        await page.addScriptTag({content:i18n});
        await page.evaluate(() => {
            window.actions = [];
            window.pending = [];
            window.fetch = async (_, {body}) => {
                const values = Object.fromEntries(body.entries());
                actions.push(values);
                const data = values.operation === 'ai'
                    ? {id:values.id,state:'accepted',request_id:'request-' + actions.length}
                    : await new Promise(resolve => pending.push(resolve));
                return {json: () => ({success:true, data})};
            };
        });
        await page.addScriptTag({path:js});
        const field = page.locator('textarea[name=translation]');
        const propose = page.getByRole('button', {name:'AI Translate This Item'});
        const btn = page.locator('.gml-use-proposal');
        const id = await page.locator('[data-queue-id]').getAttribute('data-queue-id');
        const next = async (n=1) => {
            await propose.click();
            await page.waitForFunction(n => pending.length === n,n);
            return page.evaluate(() => actions.at(-1));
        };
        const answer = async (req, state='candidate', text=candidate) => page.evaluate(async data => {
            pending.shift()(data);
            await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        }, {id,request_id:req,state,candidate:text});
        const poll = await next();
        await field.fill(draft);
        await answer(poll.request_id);
        report.preserved = (await field.inputValue()) === draft;
        if (legacy) {
            check(!report.preserved && (await field.inputValue()) === candidate, 'old script replaced in-progress draft');
            check(!poll.request_id && !poll.id && !poll.snapshot, 'old status request not bound to a task');
        } else {
            check(poll.id === id && poll.request_id && poll.snapshot, 'status bound to request and snapshot');
            check(report.preserved && await btn.count() === 1, 'draft and separate proposal');
            await page.locator('.wrap').screenshot({path:path.join(out,'review.png')});
            page.once('dialog', dialog => dialog.dismiss());
            await btn.click();
            check((await field.inputValue()) === draft, 'cancel keeps draft');
            page.once('dialog', dialog => dialog.accept());
            await btn.click();
            check((await field.inputValue()) === candidate && (await page.evaluate(() => actions.length)) === 2, 'apply fills editor without saving');
            await field.fill(draft);
            await next();
            await answer('another-request');
            check(await btn.count() === 0 && (await field.inputValue()) === draft, 'wrong request ignored');
            const previous = await next();
            const current = await next(2);
            await answer(previous.request_id);
            check(await btn.count() === 0, 'late same-row response ignored');
            const literal = 'Suggestion <strong>de test</strong>';
            await answer(current.request_id,'candidate',literal);
            check(await page.locator('.gml-workflow-proposal pre').textContent() === literal, 'candidate as plain text');
            const saved = await next();
            await answer(saved.request_id,'saved');
            check((await field.inputValue()) === draft && (await page.locator('#gml-workflow-status').textContent()).includes('Unsaved'), 'saved task does not reload over draft');
        }
        check(!report.errors.length && report.outbound === 0, 'no script error or network requests');
        fs.writeFileSync(path.join(out,'review-' + mode + '.json'),JSON.stringify(report,null,2));
        console.log(report);
    } finally { await browser.close(); }
}()).catch(e => {console.error(e);process.exitCode=1;});
