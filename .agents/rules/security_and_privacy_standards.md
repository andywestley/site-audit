# Security, Privacy & Architectural Standards

Always adhere to the following principles when modifying existing code or adding new features:

## 1. Zero Credentials & Zero PII in Repository
- **Never commit real credentials, passwords, tokens, API keys, or private SSH keys.** All secrets and credentials must be loaded from environment variables (`.env` locally, GitHub Secrets / VPS environment variables in production).
- **Never commit personally identifiable data (PII)** such as personal email addresses, phone numbers, real user account details, or production database dumps.
- Use RFC 2606 reserved domains (`example.com`, `example.org`) and synthetic fixtures for sample/seed data and unit tests.
- Maintain any proprietary, sensitive, or client-specific test journeys and private credentials in a separate private repository (`site-audit-private`).

## 2. Database Protection & Web Root Isolation
- SQLite databases (`*.sqlite`, `*.db`) and database backups must be strictly gitignored and never committed into git.
- **Directory Protection (Defense-in-Depth):** Sensitive directories (`db/`, `logs/`, `config/`, `src/`, `worker/`, `templates/`) must have `.htaccess` denying all direct web access (`Require all denied`).
- Production web deployments must point the web server DocumentRoot to `public/`.

## 3. Strict Authentication & Authorization Guardrails (OWASP)
- **No Authentication Backdoors:** Never implement hardcoded User-Agent strings, debug header bypasses, or magic query parameters to skip authentication.
- **Protect All Routes and API Endpoints:** Every route under `public/` and `public/api/` (except public entry points like `login.php` or static assets) must strictly enforce authentication check (`$auth->requireLogin()` or session validation) before executing business logic, database queries, or state mutations.
- **Session Security:** Always regenerate the session ID on successful login (`session_regenerate_id(true)`), and enforce `HttpOnly`, `SameSite=Lax` (or `Strict`), and `Secure` (over HTTPS) on session cookies.

## 4. Input Validation & Proxy/SSRF Controls
- **SSRF Prevention:** Any utility that fetches external URLs (e.g. proxying or visual inspector tools) must enforce authenticated access and strictly block private/loopback IP address ranges (such as `127.0.0.1`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `169.254.169.254`).
- **SQL Injection Prevention:** Always use parameterized PDO prepared statements. Never interpolate untrusted variables directly into SQL strings.
- **XSS Prevention:** Always escape untrusted output using `htmlspecialchars($val, ENT_QUOTES, 'UTF-8')`.

## 5. Deployment Conventions
- Target environment is a Plesk-managed Linux VPS using GitHub Actions via SSH (`appleboy/ssh-action`).
- Do not run local deployment commands directly from the terminal.
