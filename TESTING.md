# FourCore Testing Strategy & Instructions

This document outlines the automated testing strategy for the FourCore project and provides instructions for running and extending the test suite.

## 1. Testing Strategy

We employ a three-tier testing strategy to ensure reliability across the entire stack:

### Unit Testing (Isolation)
- **PHP (Backend)**: Uses **PHPUnit 11** to test core logic in `src/`.
- **Node.js (Worker)**: Uses **Vitest** to test worker logic and heuristics.

### Integration Testing (Interaction)
- Validates the interaction between components, such as repository classes and the database.

### End-to-End (E2E) Testing (User Journey)
- **Tool**: **Playwright**.
- Simulates real user interactions in a browser (e.g., login, site scanning).
- Includes **Accessibility Regression** using Axe-core to ensure the FourCore dashboard itself remains accessible.

---

## 2. Usage Instructions

### Prerequisites
- PHP 8.3+
- Node.js 18+
- Dependencies installed: `composer install` and `npm install`.

### Running PHP Unit Tests
To run all PHP unit tests:
```powershell
.\vendor\bin\phpunit
```
To run a specific test file:
```powershell
.\vendor\bin\phpunit tests\Unit\ScoringServiceTest.php
```

### Running Node.js Worker Tests
To run all worker tests:
```powershell
npx vitest run
```
To run a specific test file:
```powershell
npx vitest run worker/heuristics/CookieDetector.test.js
```

### Running E2E Tests
1. **Start the local server**:
   ```powershell
   php -S localhost:8000 -t public
   ```
2. **Run Playwright**:
   ```powershell
   npx playwright test
   ```

---

## 3. Testing Roadmap

### Phase 1: Foundation (Complete)
- [x] Infrastructure setup (PHPUnit, Vitest, Playwright).
- [x] Initial unit tests for `ScoringService` and `CookieDetector`.
- [x] Basic E2E login test.

### Phase 2: Coverage Expansion (Next Steps)
- [ ] **Repository Tests**: Full coverage for `src/` repository classes using a test database.
- [ ] **Heuristic Coverage**: Unit tests for all remaining heuristic engines in `worker/heuristics/`.
- [ ] **Golden Master Tests**: Regression tests for scanning results (ensuring specific pages produce consistent violation counts).

### Phase 3: Advanced Automation
- [ ] **CI/CD Integration**: Automatically run the full suite on every Pull Request via GitHub Actions.
- [ ] **Visual Regression**: Detect unintended UI changes using Playwright's screenshot comparison.
- [ ] **Performance Benchmarking**: Monitor scan times and resource usage.
