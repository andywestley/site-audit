# Local Development Setup Guide

To run Site Audit on your local machine for development and testing, follow these steps.

## 1. Prerequisites
Ensure you have the following installed:
- **PHP 8.1+** (must include `pdo_sqlite` and `mbstring` extensions).
- **Node.js 18+**.
- **Composer** (PHP dependency manager).

## 2. Installation Steps

1.  **Install PHP Dependencies**:
    Run this in the root directory:
    ```bash
    composer install
    ```

2.  **Install Node.js Dependencies**:
    Run this in the root directory:
    ```bash
    npm install
    ```

3.  **Start the Local Server**:
    Use PHP's built-in development server (standard on Windows/Mac/Linux):
    ```bash
    php -S localhost:80 -t public
    ```
    *Note: If you want to use a different port, e.g., 8080, use `php -S localhost:8080 -t public`.*

4.  **Initialize the Database**:
    - Open your browser to `http://localhost/`.
    - You will be automatically redirected to the Migration tool.
    - Click **"Run Migrations"** to generate the `db/database.sqlite` file and all tables.
    - Login with defaults: `admin` / `password`.

## 3. Running the Worker (Optional for Local Testing)
If you want to actually run scans locally:
```bash
node worker/index.js
```

## 4. Troubleshooting
- **Database Locked**: If you get SQLite lock errors, ensure no other process is holding the `database.sqlite` file open.
- **Node Execution**: The export features (PDF/Word) require `node` to be in your system PATH.
