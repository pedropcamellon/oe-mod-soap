import { expect, test } from "@playwright/test";

test("admin sees SOAP Note Tools installed and enabled in Module Manager", async ({ page }) => {
  const username = process.env.OE_ADMIN_USER ?? "admin";
  const password = process.env.OE_ADMIN_PASS ?? "pass";

  await page.goto("/interface/login/login.php");
  await page.locator('input[name="authUser"]').fill(username);
  await page.locator('input[name="clearPass"]').fill(password);
  await page.getByRole("button", { name: /login/i }).click();
  await page.waitForURL(/interface\/main\/tabs\/main\.php/);

  const askLater = page.getByRole("button", { name: "Ask again later", exact: true });
  await askLater.waitFor({ state: "visible", timeout: 5000 }).catch(() => undefined);
  if (await askLater.isVisible().catch(() => false)) {
    await askLater.click();
    await page.locator(".modal-backdrop").waitFor({ state: "detached" });
  }

  await page.getByRole("button", { name: "Modules", exact: true }).click();
  await page.getByText("Manage Modules", { exact: true }).click();

  const moduleManager = page.frameLocator('iframe[src*="zend_modules/public/Installer"]');
  const moduleRow = moduleManager.getByRole("row").filter({ hasText: "SOAP Note Tools" });
  await expect(moduleRow).toContainText("1.0.1");
  await expect(moduleRow).toContainText("Active");
});
