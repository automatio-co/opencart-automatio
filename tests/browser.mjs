// Installs the zip in a real OpenCart and works it in a real browser: node browser.mjs <automatio.ocmod.zip>
import assert from "node:assert/strict";
import { mkdirSync } from "node:fs";
import { chromium } from "playwright";

const site = "http://127.0.0.1:8014";
mkdirSync("shots", { recursive: true });
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1500, height: 950 } });
page.setDefaultTimeout(20_000);
let token = "";
const open = (route, more = "") => page.goto(`${site}/admin/index.php?route=${route}&user_token=${token}${more}`);

try {
  await page.goto(`${site}/admin/`);
  await page.fill("#input-username", "admin");
  await page.fill("#input-password", "Automatio-demo-1");
  await page.click("button[type=submit]");
  await page.waitForURL(/user_token=/);
  token = new URL(page.url()).searchParams.get("user_token");

  await open("marketplace/installer");
  const [chooser] = await Promise.all([page.waitForEvent("filechooser"), page.click("#button-upload")]);
  await chooser.setFiles(process.argv[2]);
  await page.locator("#extension tr", { hasText: "automatio" }).or(page.locator("tr", { hasText: "Automatio" })).first().waitFor();
  await page.waitForTimeout(1000);
  await page.locator("tr", { hasText: "Automatio" }).locator("a.btn-success").click();
  await page.locator("tr", { hasText: "Automatio" }).locator(".btn-warning").waitFor({ timeout: 40_000 });

  await open("marketplace/extension", "&type=module");
  const row = page.locator("#extension tr", { hasText: "Automatio" });
  await row.locator("a.btn-success").click();
  await row.locator("a.btn-primary").waitFor();

  const save = async (key) => {
    await open("extension/automatio/module/automatio");
    await page.locator("#input-status").check();
    await page.fill("#input-key", key);
    if (key === "wrong") await page.screenshot({ path: "shots/settings.png" });
    await page.click("button[form=form-module]");
  };
  await save("wrong");
  await page.getByText("API key is not valid").first().waitFor();
  await save("test-key");
  await page.getByText("The settings are saved").first().waitFor();
  await open("extension/automatio/module/automatio");
  assert.ok(!(await page.content()).includes("test-key"), "The key is not in the page");

  await page.locator("#menu-automatio a").click();
  const desk = page.locator(".automatio-desk");
  await desk.getByRole("button", { name: "Write a draft" }).click();
  await desk.locator("textarea").fill('Do heat pumps "work" in winter? <b> & more [hostile]');
  await desk.getByRole("button", { name: "Start" }).click();
  await desk.getByText("moves heat instead of making it").waitFor({ timeout: 30_000 });
  assert.equal(await page.evaluate(() => window.automatioInjected), undefined, "HTML from an answer was run");
  await page.screenshot({ path: "shots/panel.png" });
  const calls = await (await fetch("http://127.0.0.1:8099/calls")).json();
  assert.ok(calls.at(-1) && calls.some((call) => call.body?.goal?.includes('heat pumps "work" in winter? <b> & more')), "The text arrives as it was written");
  await desk.getByRole("button", { name: "Save as draft" }).click();
  await desk.getByRole("link", { name: "Open the draft" }).click();
  await page.waitForURL(/article_id=/);
  assert.match(await page.locator("input[name*='[name]']").first().inputValue(), /Heat pumps in short/);
  assert.match(await page.locator("textarea[name*='[description]']").first().inputValue(), /<h2>How it works<\/h2>/);
  assert.equal(await page.locator("#input-status").isChecked(), false, "The article is switched off");
  assert.equal(await page.evaluate(() => window.automatioInjected), undefined, "HTML from an answer was run in the article");
  await page.screenshot({ path: "shots/article.png" });

  // Without the token of the session nothing answers.
  const status = await page.evaluate(async () => {
    const body = new URLSearchParams({ do: "ask", kind: "research", text: "Hello", intent: "0".repeat(32) });
    const answer = await fetch("/admin/index.php?route=extension/automatio/module/automatio.desk&user_token=wrong", { method: "POST", body });
    return (await answer.text()).includes('"ref"');
  });
  assert.equal(status, false);
  console.log("The extension works in OpenCart.");
} catch (error) {
  await page.screenshot({ path: "shots/failed.png" });
  throw error;
} finally {
  await browser.close();
}
