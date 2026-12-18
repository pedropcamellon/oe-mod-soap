import { expect, test, type Frame, type Page } from "@playwright/test";
import { cleanupSoapRows, soapCounts, soapRows, soapRowIds } from "./soap-db.js";

type SoapSections = {
  subjective: string;
  objective: string;
  assessment: string;
  plan: string;
};

const patientId = "991781001";
const encounterId = "991781101";
const username = process.env.OE_USER ?? "soap_it_user_a";
const password = process.env.OE_PASS ?? "SoapItTest-2026!";

async function waitForFrame(page: Page, urlPart: string): Promise<Frame> {
  await expect
    .poll(() => page.frames().some((frame) => frame.url().includes(urlPart)), { timeout: 30_000 })
    .toBe(true);
  const frame = page.frames().find((candidate) => candidate.url().includes(urlPart));
  if (!frame) {
    throw new Error(`OpenEMR frame did not load: ${urlPart}`);
  }
  return frame;
}

test.afterEach(() => {
  cleanupSoapRows();
});

test("clinician edits and saves a real-model draft in the native SOAP form", async ({ page }) => {
  test.setTimeout(300_000);

  await page.goto("/interface/login/login.php");
  await page.locator('input[name="authUser"]').fill(username);
  await page.locator('input[name="clearPass"]').fill(password);
  await page.getByRole("button", { name: /login/i }).click();
  await page.waitForURL(/interface\/main\/tabs\/main\.php/);

  const askLater = page.getByRole("button", { name: "Ask again later", exact: true });
  await askLater.waitFor({ state: "visible", timeout: 5_000 }).catch(() => undefined);
  if (await askLater.isVisible().catch(() => false)) {
    await askLater.click();
    await page.locator(".modal-backdrop").waitFor({ state: "detached" });
  }

  await page.getByRole("textbox", { name: "Search by any demographics" }).fill("Testwell");
  await page.getByRole("textbox", { name: "Search by any demographics" }).press("Enter");
  const patientFinder = await waitForFrame(page, "/interface/main/finder/dynamic_finder.php");
  await patientFinder.getByRole("textbox", { name: "Search by Name" }).fill("Testwell");
  const patientResult = patientFinder.getByRole("link", { name: "Testwell, Alex", exact: true });
  await expect(patientResult).toBeVisible();
  await patientResult.click();
  await expect(page.getByText(`PID ${patientId}`, { exact: true })).toBeVisible();

  await page.getByText("Visit History", { exact: true }).click();
  const visitHistory = await waitForFrame(page, "/patient_file/history/encounters.php");
  const soapVisitRow = visitHistory.getByRole("cell", { name: "SOAP", exact: true }).locator("xpath=..");
  await expect(soapVisitRow).toHaveCount(1);
  await soapVisitRow.click();
  await expect(page.getByRole("link", { name: new RegExp(`\\(${encounterId}\\)`) })).toBeVisible();

  const formsFrame = await waitForFrame(page, "/patient_file/encounter/forms.php");
  const editSoapLink = formsFrame.getByRole("link", { name: /Edit/ });
  await expect(editSoapLink).toBeVisible();
  const formNavigation = page.waitForEvent(
    "framenavigated",
    (frame) => frame.url().includes("/patient_file/encounter/view_form.php"),
  );
  await editSoapLink.click();
  await formNavigation;
  const viewForm = await waitForFrame(page, "/patient_file/encounter/view_form.php");
  expect(viewForm.url()).toMatch(/view_form\.php\?id=\d+&formname=soap/);

  const soapFrame = page
    .frameLocator("#framesDisplay iframe")
    .last()
    .frameLocator('iframe[src*="view_form.php"]');
  const soapForm = soapFrame.locator('form[name="soap"]');
  await expect(soapForm).toBeVisible();
  await expect(soapFrame.locator('[data-soap-ai="input"]')).toBeVisible();
  await expect(soapFrame.locator('textarea[name="subjective"]')).toBeVisible();

  const initialCounts = soapCounts();
  const initialRows = soapRows();
  const initialRowIds = soapRowIds();
  expect(initialCounts).toEqual({ form_soap: 1, forms_soap: 1 });
  expect(initialRowIds).toHaveLength(1);
  expect(initialRows).toEqual([
    { subjective: "", objective: "", assessment: "", plan: "" },
  ]);

  const roughNote =
    "pt reports intermittent mild left knee pain for one week, worse with walking. denies injury. " +
    "exam: full range of motion, no swelling. assessment: likely strain. plan: rest and follow up in one week.";
  await soapFrame.locator('[data-soap-ai="input"]').fill(roughNote);
  const generateStartedAt = Date.now();
  await soapFrame.locator('[data-soap-ai="button"]').click();

  const subjective = soapFrame.locator('textarea[name="subjective"]');
  await expect(subjective).not.toHaveValue("");
  const sections: SoapSections = {
    subjective: await subjective.inputValue(),
    objective: await soapFrame.locator('textarea[name="objective"]').inputValue(),
    assessment: await soapFrame.locator('textarea[name="assessment"]').inputValue(),
    plan: await soapFrame.locator('textarea[name="plan"]').inputValue(),
  };
  for (const section of Object.values(sections)) {
    expect(section.trim()).not.toBe("");
  }
  console.log(`Real local-model generation latency: ${Date.now() - generateStartedAt} ms`);
  expect(soapCounts()).toEqual(initialCounts);
  expect(soapRows()).toEqual(initialRows);
  expect(soapRowIds()).toEqual(initialRowIds);

  const saveResponse = page.waitForResponse(
    (response) =>
      response.url().includes("/interface/forms/soap/save.php") && response.request().method() === "POST",
    { timeout: 45_000 },
  );
  await soapFrame.getByRole("button", { name: /Save/ }).click();
  await saveResponse;

  expect(soapCounts()).toEqual({ form_soap: 1, forms_soap: 1 });
  expect(soapRows()).toEqual([sections]);
  expect(soapRowIds()).toEqual(initialRowIds);
});
