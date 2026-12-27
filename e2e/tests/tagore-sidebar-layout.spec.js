const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const erpStyles = fs.readFileSync(
  path.resolve(__dirname, '../../public/tagore-erp.css'),
  'utf8'
);
const designSystem = fs.readFileSync(
  path.resolve(__dirname, '../../public/css/erp-design-system.css'),
  'utf8'
);

const layouts = [
  {
    name: 'standalone with shared topbar',
    markup: '<header class="tg-shell-topbar">Header</header><div class="tg-standalone-sidebar"><aside class="tg-shell-sidebar">Sidebar</aside></div><main class="shell">Content</main>',
    contentSelector: 'main',
  },
  {
    name: 'standalone without topbar',
    markup: '<div class="tg-standalone-sidebar"><aside class="tg-shell-sidebar">Sidebar</aside></div><main class="shell">Content</main>',
    contentSelector: 'main',
  },
  {
    name: 'nested application shell',
    markup: '<div class="tg-standalone-sidebar"><aside class="tg-shell-sidebar">Sidebar</aside></div><div class="tg-shell"><header class="tg-topbar">Header</header><main>Content</main></div>',
    contentSelector: '.tg-shell',
  },
  {
    name: 'admissions workspace shell',
    markup: '<div class="tg-standalone-sidebar"><aside class="tg-shell-sidebar">Sidebar</aside></div><div class="tg-admissions"><header>Header</header><main>Content</main></div>',
    contentSelector: '.tg-admissions',
  },
  {
    name: 'family cashier workspace with padded wrapper',
    markup: '<div class="tg-standalone-sidebar"><aside class="tg-shell-sidebar">Sidebar</aside></div><div class="family-wrap" style="width:100%;max-width:1440px;box-sizing:border-box;margin:auto;padding:0 24px 50px"><header class="tg-topbar">Header</header><main>Content</main></div>',
    contentSelector: '.family-wrap',
  },
];

test('shared workspace navigation never covers page content at desktop and mobile widths', async ({ page }) => {
  for (const width of [1440, 1024, 760, 390]) {
    await page.setViewportSize({ width, height: 900 });

    for (const layout of layouts) {
      await page.setContent('<!doctype html><html><head></head><body class="tg-app tg-standalone-module">' + layout.markup + '</body></html>');
      await page.addStyleTag({ content: erpStyles });
      await page.addStyleTag({ content: designSystem });

      const geometry = await page.evaluate((contentSelector) => {
        const sidebar = document.querySelector('.tg-standalone-sidebar').getBoundingClientRect();
        const content = document.querySelector(contentSelector).getBoundingClientRect();
        return {
          viewport: window.innerWidth,
          document: document.documentElement.scrollWidth,
          sidebar: { left: sidebar.left, right: sidebar.right, top: sidebar.top, bottom: sidebar.bottom },
          content: { left: content.left, right: content.right, top: content.top, bottom: content.bottom },
        };
      }, layout.contentSelector);

      expect(
        geometry.document,
        layout.name + ' must not horizontally overflow at ' + width + 'px: ' + JSON.stringify(geometry)
      ).toBeLessThanOrEqual(width + 2);

      if (width > 760) {
        expect(
          geometry.content.left,
          layout.name + ' content must start after the sidebar at ' + width + 'px'
        ).toBeGreaterThanOrEqual(geometry.sidebar.right + 8);
      } else {
        expect(
          geometry.content.top,
          layout.name + ' content must start below the mobile navigation at ' + width + 'px'
        ).toBeGreaterThanOrEqual(geometry.sidebar.bottom - 1);
      }
    }
  }
});
