const { test, expect } = require('@playwright/test');

test.describe('Login Page', () => {
  test('should load the login page', async ({ page }) => {
    // We expect the server to be running on http://localhost:8000
    await page.goto('/login.php');
    
    // Check if the login form exists
    const loginForm = page.locator('form');
    await expect(loginForm).toBeVisible();
    
    // Check for username and password fields
    await expect(page.locator('input[name="username"]')).toBeVisible();
    await expect(page.locator('input[name="password"]')).toBeVisible();
  });

  test('should have the correct title', async ({ page }) => {
    await page.goto('/login.php');
    await expect(page).toHaveTitle(/Login/i);
  });
});
