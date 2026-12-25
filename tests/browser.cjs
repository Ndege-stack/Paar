const browsers=require('playwright-core');
const assert=require('node:assert/strict');
module.exports=async root=>{
for (const engine of (process.env.PAAR_BROWSERS || 'chromium').split(',')) {
const browser=await browsers[engine].launch({executablePath:engine==='chromium'?process.env.CHROME_PATH:undefined,headless:true});
try{
const page=await browser.newPage({viewport:{width:390,height:844},reducedMotion:'reduce'});
page.setDefaultTimeout(12000);
await page.route('**/*',route=>route.request().url().startsWith(root)?route.continue():route.abort());
await page.goto(root+'index.php');
assert(await page.getByText('Record each scheduled dose').isVisible());
assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
page.on('pageerror',e=>console.error('Page error',e.message));
await page.goto(root+'login.php');
await page.fill('[name=email]','admin@example.org');await page.fill('[name=password]','GoodTest9!');
await page.click('button[type=submit]');await page.waitForURL('**/admin/dashboard.php');
await page.goto(root+'admin/notifications.php');
await page.check('input[value=one]');assert(await page.locator('#patient_id').evaluate(el=>el.required));
await page.check('input[value=all]');assert(await page.locator('#broadcast-check').isVisible());
await page.route('**/admin/appointments.php',async route=>{await new Promise(r=>setTimeout(r,1100));await route.continue()});
const preview=await page.evaluate(async()=>{
 document.querySelector('a[href$="/admin/appointments.php"]').click();
 await new Promise(r=>setTimeout(r,450));
 const parts=document.querySelectorAll('#page-preview i');
 return [parts.length,parts.length?getComputedStyle(parts[0]).animationName:null];
});
assert.deepEqual(preview,[8,'none']);
await page.waitForURL('**/admin/appointments.php');
assert.equal(await page.locator('#page-preview').count(),0);
await page.locator('.sort-button').first().press('Enter');
assert.equal(await page.locator('[aria-sort]').count(),1);
console.log('PASS mobile '+engine+' login, audience controls, delayed skeleton, reduced motion and keyboard sorting');
}finally{await browser.close()}
}
};