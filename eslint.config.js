const globals = require('globals');

module.exports = [
    {
        files: ['worker/**/*.js'],
        languageOptions: {
            ecmaVersion: 2022,
            sourceType: 'commonjs',
            globals: {
                ...globals.node,
                ...globals.browser,
                axe: 'readonly'
            }
        },
        rules: {
            'no-undef': 'error',
            'no-redeclare': 'error',
            'no-unreachable': 'error',
            'no-dupe-keys': 'error'
        }
    },
    {
        files: ['worker/**/*.test.js', 'tests/**/*.js'],
        languageOptions: {
            ecmaVersion: 2022,
            sourceType: 'module',
            globals: {
                ...globals.node,
                ...globals.browser,
                describe: 'readonly',
                it: 'readonly',
                test: 'readonly',
                expect: 'readonly',
                beforeEach: 'readonly',
                afterEach: 'readonly',
                beforeAll: 'readonly',
                afterAll: 'readonly'
            }
        }
    }
];
