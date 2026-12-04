"use strict";
// Targeted keyboard/label/native validation checks, not WCAG certification.
// Only a synthetic WordPress page inside the private QA network is permitted.
const { chromium } = require("playwright");
const id = Number(process.env.ZMP_QA_FORM_PAGE);
const result = {};
(async () => {
  if (!Number.isSafeInteger(id) || id < 1) throw new Error("Invalid synthetic page");
  const browser = await chromium.launch({headless:true,args:["--no-sandbox","--disable-dev-shm-usage","--disable-background-networking"],timeout:15000});
  try {
    for (const [key,viewport] of [["desktop",{width:1366,height:768}],["mobile",{width:390,height:844}]]) {
      const context = await browser.newContext({viewport});
      const checks = result[key] = {pageErrors:0,blockedPosts:0};
      await context.route("**/*",route => {
        const req=route.request(), url=new URL(req.url());
        if(url.origin!=="http://web:8080") return route.abort("blockedbyclient");
        if(req.method()!=="GET"&&req.method()!=="HEAD"){
          checks.blockedPosts++;
          return route.abort("blockedbyclient");
        }
        return route.continue();
      });
      const page=await context.newPage();
      page.on("pageerror",()=>checks.pageErrors++);
      const response=await page.goto("http://web:8080/?page_id="+id,{waitUntil:"domcontentloaded",timeout:22000});
      const form=page.locator(".elementor-element-1a2b3c4d form");
      const email=form.getByRole("textbox",{name:"Email",exact:false});
      const submit=form.getByRole("button",{name:"Submit",exact:true});
      await email.waitFor({state:"visible",timeout:10000});
      checks.pageLoaded=response.ok();
      checks.labelAndRequired=await email.evaluate(el=>el.type==="email"&&el.required&&Array.from(el.labels||[]).some(l=>l.textContent.trim().includes("Email")));
      checks.submitAccessible=await submit.isVisible();
      // Traverse from the actual document start, rather than programmatic
      // focus on the target. A finite cap identifies possible keyboard traps.
      await page.evaluate(()=>{document.activeElement?.blur();window.scrollTo(0,0);});
      let reached=false;
      for(let i=0;i<120;i++){
        await page.keyboard.press("Tab");
        if(await email.evaluate(el=>document.activeElement===el)){reached=true;break;}
      }
      checks.emailKeyboardReachable=reached;
      if(reached){
        const focusStyle=await email.evaluate(el=>{const s=getComputedStyle(el);return {focusVisible:el.matches(":focus-visible"),outline:s.outlineStyle,outlineWidth:s.outlineWidth,boxShadow:s.boxShadow};});
        checks.focusDiagnostic=focusStyle; // Computed styles are not pixel-level proof.
        checks.emailVisibleFocus=focusStyle.focusVisible&&focusStyle.outline==="solid"&&parseFloat(focusStyle.outlineWidth)>=2;
        await page.keyboard.press("Tab");
        checks.forwardTab=await submit.evaluate(el=>document.activeElement===el);
        checks.submitVisibleFocus=await submit.evaluate(el=>{const s=getComputedStyle(el);return el.matches(":focus-visible")&&s.outlineStyle==="solid"&&parseFloat(s.outlineWidth)>=2;});
        await page.emulateMedia({forcedColors:"active"});
        checks.forcedColorsFocus=await submit.evaluate(el=>{const s=getComputedStyle(el);return matchMedia("(forced-colors: active)").matches&&el.matches(":focus-visible")&&s.outlineStyle==="solid"&&parseFloat(s.outlineWidth)>=2&&s.outlineColor!=="rgba(0, 0, 0, 0)";});
        await page.emulateMedia({forcedColors:"none"});
        await page.keyboard.press("Shift+Tab");
        checks.reverseTab=await email.evaluate(el=>document.activeElement===el);
        await page.keyboard.press("Tab");
        await page.keyboard.press("Enter");
        checks.emptyRequiredRejected=await email.evaluate(el=>el.validity.valueMissing&&!el.validity.valid&&document.activeElement===el);
        await email.fill("not-an-email");
        await page.keyboard.press("Tab");
        await page.keyboard.press("Enter");
        checks.invalidEmailRejected=await email.evaluate(el=>el.validity.typeMismatch&&!el.validity.valid&&document.activeElement===el);
        await email.fill("synthetic@example.invalid");
        checks.validEmailAccepted=await email.evaluate(el=>el.validity.valid);
      }
      await context.close();
    }
  } finally {await browser.close();}
})().catch(e=>{result.error=e.name+":"+e.message.slice(0,200);}).finally(()=>{
  console.log("ZMP_FORM_A11Y_JSON="+JSON.stringify(result));
  const required=["pageLoaded","labelAndRequired","submitAccessible","emailKeyboardReachable","forwardTab","reverseTab","emailVisibleFocus","submitVisibleFocus","forcedColorsFocus","emptyRequiredRejected","invalidEmailRejected","validEmailAccepted"];
  if(result.error||!["desktop","mobile"].every(k=>result[k]&&required.every(x=>result[k][x]===true)&&result[k].pageErrors===0&&result[k].blockedPosts===0))process.exitCode=1;
});
