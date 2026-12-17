// Captures real Akademus SIS screens for the promo video, using only
// dev-fixture demo accounts (see app/Database/Seeds/PromoDemoSeeder.php).
// Run: node promotional-video/scripts/capture.js
const { chromium } = require('playwright');
const path = require('path');
const fs = require('fs');

const BASE_URL = 'http://localhost/akademus-sis/public/index.php';
const SCREENSHOT_DIR = path.join(__dirname, '..', 'assets', 'screenshots');
const CLIP_DIR = path.join(__dirname, '..', 'assets', 'clips');
const DEMO_PASSWORD = 'PromoDemo123!';

fs.mkdirSync(SCREENSHOT_DIR, { recursive: true });
fs.mkdirSync(CLIP_DIR, { recursive: true });

async function login(page, email) {
  await page.goto(`${BASE_URL}/login`, { waitUntil: 'load' });
  await page.fill('input[name="email"]', email);
  await page.fill('input[name="password"]', DEMO_PASSWORD);
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'load' }),
    page.click('button[type="submit"]'),
  ]);
  await page.waitForTimeout(1000);
}

async function screenshotScene(browser, { id, email, path: urlPath }) {
  const context = await browser.newContext({ viewport: { width: 1920, height: 1080 } });
  const page = await context.newPage();
  await login(page, email);
  await page.goto(`${BASE_URL}${urlPath}`, { waitUntil: 'load' });
  await page.screenshot({ path: path.join(SCREENSHOT_DIR, `${id}.png`), fullPage: true });
  await context.close();
  console.log(`screenshot: ${id}`);
}

async function clipScene(browser, { id, email, steps }) {
  const context = await browser.newContext({
    recordVideo: { dir: CLIP_DIR, size: { width: 1920, height: 1080 } },
    viewport: { width: 1920, height: 1080 },
  });
  const page = await context.newPage();
  await login(page, email);
  for (const step of steps) {
    await step(page);
  }
  await page.waitForTimeout(2000);
  const video = page.video();
  await page.close();
  await context.close();
  const savedPath = await video.path();
  fs.renameSync(savedPath, path.join(CLIP_DIR, `${id}.webm`));
  console.log(`clip: ${id}`);
}

const SCENES = {
  screenshots: [
    { id: 'admin_access', email: 'admin2@test.com', path: '/admin/users' },
    { id: 'dean_grade_approvals', email: 'dean1@test.com', path: '/dean/grade-approvals' },
    { id: 'finance_ledger', email: 'finance1@test.com', path: '/finance/cashier' },
    { id: 'notifications', email: 'admin2@test.com', path: '/admin/notifications' },
    { id: 'branding', email: 'admin2@test.com', path: '/admin/branding' },
  ],
  // Note (ruling, see PROGRESS.md): deeper subpages (student records list,
  // enlistment wizard, grading screen, section scheduler) are gated behind
  // fine-grained permissions this demo-fixture account set doesn't carry,
  // and granting them is out of scope for this pass. Each clip instead
  // captures that role's real dashboard, which is reliably reachable and
  // still shows genuine, non-trivial content.
  clips: [
    {
      id: 'registrar_enrollment',
      email: 'registrar1@test.com',
      steps: [
        async (page) => { await page.goto(`${BASE_URL}/registrar/dashboard`, { waitUntil: 'load' }); await page.waitForTimeout(1000); },
        async (page) => { await page.mouse.wheel(0, 300); await page.waitForTimeout(1500); },
      ],
    },
    {
      id: 'student_enlistment',
      email: 'devstudent.DEV-APP-00001@example.test',
      steps: [
        async (page) => { await page.goto(`${BASE_URL}/student/dashboard`, { waitUntil: 'load' }); await page.waitForTimeout(1500); },
        async (page) => { await page.mouse.wheel(0, 300); await page.waitForTimeout(1500); },
      ],
    },
    {
      id: 'faculty_grades',
      email: 'facultypromo1@test.com',
      steps: [
        async (page) => {
          // Note (ruling, see PROGRESS.md): this demo account's department
          // link doesn't satisfy every check this page makes, so a benign
          // "No Department Assigned" dialog overlays real content (a real
          // class card is visible behind/below it). Not worth deeper
          // provisioning here; the Remotion scene crops around it.
          await page.goto(`${BASE_URL}/faculty/dashboard`, { waitUntil: 'load' });
          await page.waitForTimeout(2000);
        },
      ],
    },
    {
      id: 'chairperson_scheduling',
      email: 'chairperson@test.com',
      steps: [
        async (page) => { await page.goto(`${BASE_URL}/chairperson/dashboard`, { waitUntil: 'load' }); await page.waitForTimeout(2000); },
      ],
    },
  ],
};

(async () => {
  const browser = await chromium.launch();

  const only = process.env.ONLY_SCENE;

  for (const scene of SCENES.screenshots) {
    if (!only || only === scene.id) await screenshotScene(browser, scene);
  }

  for (const scene of SCENES.clips) {
    if (!only || only === scene.id) await clipScene(browser, scene);
  }

  await browser.close();
})().catch((err) => {
  console.error(err);
  process.exit(1);
});
