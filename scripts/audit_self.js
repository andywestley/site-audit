#!/usr/bin/env node

/**
 * @file audit_self.js
 * @description Standalone Accessibility Self-Audit Runner for Site Audit.
 * Evaluates the application's own UI across static (Axe), COGA/neurodivergence, and heuristics
 * scanners with prioritized WCAG 2.2 AA reference mapping, persistent historical ledger logging,
 * and comprehensive remediation tracking.
 */

const puppeteer = require('puppeteer');
const path = require('path');
const fs = require('fs');

// Import scanners
const StaticScanner = require('../worker/engines/StaticScanner');
const CogaScanner = require('../worker/engines/CogaScanner');
const HeuristicsScanner = require('../worker/engines/HeuristicsScanner');

// Parse CLI Arguments
const args = process.argv.slice(2);
function getArg(flag, defaultValue = null) {
    const match = args.find(a => a.startsWith(`--${flag}=`));
    if (match) return match.split('=')[1];
    if (args.includes(`--${flag}`)) return true;
    return defaultValue;
}

const BASE_URL = (getArg('url') || process.env.BASE_URL || 'http://localhost:8000').replace(/\/+$/, '');
const USERNAME = getArg('user') || process.env.SITE_AUDIT_USER || 'admin';
const PASSWORD = getArg('password') || process.env.SITE_AUDIT_PASS || 'admin';
const IS_HEADLESS = !args.includes('--no-headless');
const REPORT_PATH = path.resolve(__dirname, '..', getArg('output') || 'logs/self_accessibility_report.md');
const HISTORY_PATH = path.resolve(__dirname, '..', getArg('history') || 'logs/self_audit_history.json');
const IS_HISTORY_VIEW = args.includes('--history-view') || args.includes('--history-only') || args.includes('--history');
const IS_CLEAR_HISTORY = args.includes('--clear-history');

// ANSI Color Helpers
const colors = {
    reset: '\x1b[0m',
    bright: '\x1b[1m',
    dim: '\x1b[2m',
    red: '\x1b[31m',
    green: '\x1b[32m',
    yellow: '\x1b[33m',
    blue: '\x1b[34m',
    magenta: '\x1b[35m',
    cyan: '\x1b[36m',
    gray: '\x1b[90m'
};

// WCAG Criteria Knowledge Base
const WCAG_CRITERIA_MAP = {
    '111': { ref: '1.1.1', name: 'Non-text Content', level: 'A', version: '2.0' },
    '121': { ref: '1.2.1', name: 'Audio-only and Video-only (Prerecorded)', level: 'A', version: '2.0' },
    '122': { ref: '1.2.2', name: 'Captions (Prerecorded)', level: 'A', version: '2.0' },
    '123': { ref: '1.2.3', name: 'Audio Description or Media Alternative', level: 'A', version: '2.0' },
    '124': { ref: '1.2.4', name: 'Captions (Live)', level: 'AA', version: '2.0' },
    '125': { ref: '1.2.5', name: 'Audio Description (Prerecorded)', level: 'AA', version: '2.0' },
    '131': { ref: '1.3.1', name: 'Info and Relationships', level: 'A', version: '2.0' },
    '132': { ref: '1.3.2', name: 'Meaningful Sequence', level: 'A', version: '2.0' },
    '133': { ref: '1.3.3', name: 'Sensory Characteristics', level: 'A', version: '2.0' },
    '134': { ref: '1.3.4', name: 'Orientation', level: 'AA', version: '2.1' },
    '135': { ref: '1.3.5', name: 'Identify Input Purpose', level: 'AA', version: '2.1' },
    '141': { ref: '1.4.1', name: 'Use of Color', level: 'A', version: '2.0' },
    '142': { ref: '1.4.2', name: 'Audio Control', level: 'A', version: '2.0' },
    '143': { ref: '1.4.3', name: 'Contrast (Minimum)', level: 'AA', version: '2.0' },
    '144': { ref: '1.4.4', name: 'Resize Text', level: 'AA', version: '2.0' },
    '145': { ref: '1.4.5', name: 'Images of Text', level: 'AA', version: '2.0' },
    '146': { ref: '1.4.6', name: 'Contrast (Enhanced)', level: 'AAA', version: '2.0' },
    '1410': { ref: '1.4.10', name: 'Reflow', level: 'AA', version: '2.1' },
    '1411': { ref: '1.4.11', name: 'Non-text Contrast', level: 'AA', version: '2.1' },
    '1412': { ref: '1.4.12', name: 'Text Spacing', level: 'AA', version: '2.1' },
    '1413': { ref: '1.4.13', name: 'Content on Hover or Focus', level: 'AA', version: '2.1' },
    '211': { ref: '2.1.1', name: 'Keyboard', level: 'A', version: '2.0' },
    '212': { ref: '2.1.2', name: 'No Keyboard Trap', level: 'A', version: '2.0' },
    '214': { ref: '2.1.4', name: 'Character Key Shortcuts', level: 'A', version: '2.1' },
    '221': { ref: '2.2.1', name: 'Timing Adjustable', level: 'A', version: '2.0' },
    '222': { ref: '2.2.2', name: 'Pause, Stop, Hide', level: 'A', version: '2.0' },
    '241': { ref: '2.4.1', name: 'Bypass Blocks', level: 'A', version: '2.0' },
    '242': { ref: '2.4.2', name: 'Page Titled', level: 'A', version: '2.0' },
    '243': { ref: '2.4.3', name: 'Focus Order', level: 'A', version: '2.0' },
    '244': { ref: '2.4.4', name: 'Link Purpose (In Context)', level: 'A', version: '2.0' },
    '245': { ref: '2.4.5', name: 'Multiple Ways', level: 'AA', version: '2.0' },
    '246': { ref: '2.4.6', name: 'Headings and Labels', level: 'AA', version: '2.0' },
    '247': { ref: '2.4.7', name: 'Focus Visible', level: 'AA', version: '2.0' },
    '2411': { ref: '2.4.11', name: 'Focus Not Obscured (Minimum)', level: 'AA', version: '2.2' },
    '2412': { ref: '2.4.12', name: 'Focus Not Obscured (Enhanced)', level: 'AAA', version: '2.2' },
    '2413': { ref: '2.4.13', name: 'Focus Appearance', level: 'AAA', version: '2.2' },
    '251': { ref: '2.5.1', name: 'Pointer Gestures', level: 'A', version: '2.1' },
    '252': { ref: '2.5.2', name: 'Pointer Cancellation', level: 'A', version: '2.1' },
    '253': { ref: '2.5.3', name: 'Label in Name', level: 'A', version: '2.1' },
    '254': { ref: '2.5.4', name: 'Motion Actuation', level: 'A', version: '2.1' },
    '257': { ref: '2.5.7', name: 'Dragging Movements', level: 'AA', version: '2.2' },
    '258': { ref: '2.5.8', name: 'Target Size (Minimum)', level: 'AA', version: '2.2' },
    '255': { ref: '2.5.5', name: 'Target Size (Enhanced)', level: 'AAA', version: '2.1' },
    '311': { ref: '3.1.1', name: 'Language of Page', level: 'A', version: '2.0' },
    '312': { ref: '3.1.2', name: 'Language of Parts', level: 'AA', version: '2.0' },
    '321': { ref: '3.2.1', name: 'On Focus', level: 'A', version: '2.0' },
    '322': { ref: '3.2.2', name: 'On Input', level: 'A', version: '2.0' },
    '323': { ref: '3.2.3', name: 'Consistent Navigation', level: 'AA', version: '2.0' },
    '324': { ref: '3.2.4', name: 'Consistent Identification', level: 'AA', version: '2.0' },
    '326': { ref: '3.2.6', name: 'Consistent Help', level: 'A', version: '2.2' },
    '331': { ref: '3.3.1', name: 'Error Identification', level: 'A', version: '2.0' },
    '332': { ref: '3.3.2', name: 'Labels or Instructions', level: 'A', version: '2.0' },
    '333': { ref: '3.3.3', name: 'Error Suggestion', level: 'AA', version: '2.0' },
    '334': { ref: '3.3.4', name: 'Error Prevention (Legal/Financial)', level: 'AA', version: '2.0' },
    '337': { ref: '3.3.7', name: 'Redundant Entry', level: 'A', version: '2.2' },
    '338': { ref: '3.3.8', name: 'Accessible Authentication (Minimum)', level: 'AA', version: '2.2' },
    '339': { ref: '3.3.9', name: 'Accessible Authentication (Enhanced)', level: 'AAA', version: '2.2' },
    '411': { ref: '4.1.1', name: 'Parsing', level: 'A', version: '2.0' },
    '412': { ref: '4.1.2', name: 'Name, Role, Value', level: 'A', version: '2.0' },
    '413': { ref: '4.1.3', name: 'Status Messages', level: 'AA', version: '2.1' }
};

/**
 * Resolves standard WCAG reference, level, and compliance priority from tags & code.
 */
function resolveWcagReference(issue) {
    const rawTag = issue.wcag || '';
    const code = issue.code || '';
    const source = issue.source_type || '';

    // 1. Check for specific WCAG criteria tag (e.g. wcag143, wcag258, wcag311)
    const match = rawTag.match(/wcag(\d{3,4})/i) || code.match(/wcag(\d{3,4})/i);
    if (match) {
        const cid = match[1];
        if (WCAG_CRITERIA_MAP[cid]) {
            const item = WCAG_CRITERIA_MAP[cid];
            const isInScope = item.level === 'A' || item.level === 'AA';
            return {
                refText: `WCAG ${item.version} § ${item.ref} ${item.name}`,
                shortRef: `${item.ref} (${item.level})`,
                level: item.level,
                version: item.version,
                isInScopeWcag22AA: isInScope,
                category: isInScope ? 'WCAG 2.2 AA Scope' : 'WCAG Level AAA',
                priorityScore: isInScope ? 1 : 3
            };
        }
    }

    // 2. Specific Heuristic / Rule mappings
    if (code === 'target-size' || code === 'touch-target' || code === 'small-click-target') {
        return {
            refText: 'WCAG 2.2 § 2.5.8 Target Size (Minimum)',
            shortRef: '2.5.8 (AA)',
            level: 'AA',
            version: '2.2',
            isInScopeWcag22AA: true,
            category: 'WCAG 2.2 AA Scope',
            priorityScore: 1
        };
    }
    if (code === 'color-contrast') {
        return {
            refText: 'WCAG 2.0 § 1.4.3 Contrast (Minimum)',
            shortRef: '1.4.3 (AA)',
            level: 'AA',
            version: '2.0',
            isInScopeWcag22AA: true,
            category: 'WCAG 2.2 AA Scope',
            priorityScore: 1
        };
    }
    if (code === 'color-contrast-enhanced') {
        return {
            refText: 'WCAG 2.0 § 1.4.6 Contrast (Enhanced)',
            shortRef: '1.4.6 (AAA)',
            level: 'AAA',
            version: '2.0',
            isInScopeWcag22AA: false,
            category: 'WCAG Level AAA',
            priorityScore: 3
        };
    }
    if (code === 'focus-not-obscured') {
        return {
            refText: 'WCAG 2.2 § 2.4.11 Focus Not Obscured (Minimum)',
            shortRef: '2.4.11 (AA)',
            level: 'AA',
            version: '2.2',
            isInScopeWcag22AA: true,
            category: 'WCAG 2.2 AA Scope',
            priorityScore: 1
        };
    }
    if (code === 'accessible-authentication') {
        return {
            refText: 'WCAG 2.2 § 3.3.8 Accessible Authentication (Minimum)',
            shortRef: '3.3.8 (AA)',
            level: 'AA',
            version: '2.2',
            isInScopeWcag22AA: true,
            category: 'WCAG 2.2 AA Scope',
            priorityScore: 1
        };
    }
    if (code === 'focus-invisible' || code === 'focus-visible') {
        return {
            refText: 'WCAG 2.1 § 2.4.7 Focus Visible',
            shortRef: '2.4.7 (AA)',
            level: 'AA',
            version: '2.0',
            isInScopeWcag22AA: true,
            category: 'WCAG 2.2 AA Scope',
            priorityScore: 1
        };
    }

    // 3. COGA / Neurodivergence Guidelines
    if (source === 'coga' || rawTag.includes('coga') || rawTag.includes('neurodivergence') || code.startsWith('COGA_')) {
        let cogaRef = 'COGA Cognitive Accessibility Guideline';
        if (code.includes('G2_NO_NAV')) cogaRef = 'COGA § 4.3 Ensure Clear Navigation & Landmarks';
        else if (code.includes('G6_MISSING_AUTOCOMPLETE')) cogaRef = 'COGA / WCAG 2.1 § 1.3.5 Identify Input Purpose';
        else if (code.includes('G7_NO_SUPPORT')) cogaRef = 'COGA / WCAG 2.2 § 3.2.6 Consistent Help';
        else if (code.includes('G1_')) cogaRef = 'COGA § 4.2 Interactive Semantics & Predictability';

        return {
            refText: cogaRef,
            shortRef: 'COGA / Neuro',
            level: 'Advisory (COGA)',
            version: 'COGA 1.0',
            isInScopeWcag22AA: false,
            category: 'COGA / Neurodivergence',
            priorityScore: 2
        };
    }

    // 4. Best Practices & Layout Landmarks
    if (rawTag.includes('best-practice') || code === 'landmark-one-main' || code === 'region' || code === 'page-has-heading-one') {
        return {
            refText: 'W3C Best Practice (Usability & Semantics)',
            shortRef: 'Best Practice',
            level: 'Advisory',
            version: 'W3C',
            isInScopeWcag22AA: false,
            category: 'Best Practice',
            priorityScore: 3
        };
    }

    // Default Fallback
    return {
        refText: rawTag || 'General Accessibility Standard',
        shortRef: rawTag || 'Standard',
        level: 'Advisory',
        version: 'N/A',
        isInScopeWcag22AA: false,
        category: 'Advisory',
        priorityScore: 4
    };
}

function normalizeImpact(type) {
    if (!type) return 'moderate';
    const lower = String(type).toLowerCase();
    if (lower === 'critical' || lower === 'error') return 'critical';
    if (lower === 'serious') return 'serious';
    if (lower === 'warning' || lower === 'moderate') return 'moderate';
    return 'minor';
}

function loadHistory() {
    try {
        if (fs.existsSync(HISTORY_PATH)) {
            const raw = fs.readFileSync(HISTORY_PATH, 'utf8');
            const data = JSON.parse(raw);
            if (Array.isArray(data)) return data;
        }
    } catch (e) {
        console.warn(`${colors.yellow}Warning reading history file:${colors.reset} ${e.message}`);
    }
    return [];
}

function saveHistory(history) {
    try {
        const dir = path.dirname(HISTORY_PATH);
        if (!fs.existsSync(dir)) fs.mkdirSync(dir, { recursive: true });
        fs.writeFileSync(HISTORY_PATH, JSON.stringify(history, null, 2), 'utf8');
    } catch (e) {
        console.error(`${colors.red}Failed to save scan history:${colors.reset} ${e.message}`);
    }
}

/**
 * Calculates granular remediation deltas comparing current run to previous and baseline.
 */
function computeRemediations(currentRecord, previousRecord, baselineRecord) {
    const remediations = {
        sincePrevious: {
            deltaAA: 0,
            deltaTotal: 0,
            percentChangeAA: '0.0%',
            fixedRules: [],
            regressedRules: [],
            cleanPages: []
        },
        sinceBaseline: {
            deltaAA: 0,
            deltaTotal: 0,
            percentChangeAA: '0.0%',
            allTimeResolvedRules: [],
            allTimeCleanPages: []
        }
    };

    if (previousRecord) {
        const diffAA = currentRecord.wcag22AA - previousRecord.wcag22AA;
        const diffTotal = currentRecord.total - previousRecord.total;
        remediations.sincePrevious.deltaAA = diffAA;
        remediations.sincePrevious.deltaTotal = diffTotal;
        remediations.sincePrevious.percentChangeAA = previousRecord.wcag22AA > 0 
            ? `${((diffAA / previousRecord.wcag22AA) * 100).toFixed(1)}%` 
            : '0.0%';

        const prevRules = previousRecord.ruleBreakdown || {};
        const currRules = currentRecord.ruleBreakdown || {};
        const allRuleKeys = new Set([...Object.keys(prevRules), ...Object.keys(currRules)]);

        allRuleKeys.forEach(k => {
            const prevCount = prevRules[k]?.count || 0;
            const currCount = currRules[k]?.count || 0;
            const ruleMeta = currRules[k] || prevRules[k];
            const change = currCount - prevCount;

            if (change < 0) {
                remediations.sincePrevious.fixedRules.push({
                    code: k,
                    refText: ruleMeta.refText,
                    isInScopeWcag22AA: ruleMeta.isInScopeWcag22AA,
                    prevCount,
                    currCount,
                    reduction: Math.abs(change),
                    isFullyResolved: currCount === 0
                });
            } else if (change > 0) {
                remediations.sincePrevious.regressedRules.push({
                    code: k,
                    refText: ruleMeta.refText,
                    isInScopeWcag22AA: ruleMeta.isInScopeWcag22AA,
                    prevCount,
                    currCount,
                    increase: change,
                    isNew: prevCount === 0
                });
            }
        });

        // Clean pages in current run
        Object.entries(currentRecord.pageBreakdown || {}).forEach(([pName, pData]) => {
            if (pData.wcag22AA === 0) {
                remediations.sincePrevious.cleanPages.push(pName);
            }
        });
    }

    if (baselineRecord) {
        const baseAA = baselineRecord.wcag22AA;
        const diffAA = currentRecord.wcag22AA - baseAA;
        const diffTotal = currentRecord.total - baselineRecord.total;
        remediations.sinceBaseline.deltaAA = diffAA;
        remediations.sinceBaseline.deltaTotal = diffTotal;
        remediations.sinceBaseline.percentChangeAA = baseAA > 0 
            ? `${((diffAA / baseAA) * 100).toFixed(1)}%` 
            : '0.0%';

        const baseRules = baselineRecord.ruleBreakdown || {};
        const currRules = currentRecord.ruleBreakdown || {};

        Object.keys(baseRules).forEach(k => {
            if (!currRules[k] || currRules[k].count === 0) {
                remediations.sinceBaseline.allTimeResolvedRules.push({
                    code: k,
                    refText: baseRules[k].refText,
                    baselineCount: baseRules[k].count,
                    isInScopeWcag22AA: baseRules[k].isInScopeWcag22AA
                });
            }
        });

        Object.entries(currentRecord.pageBreakdown || {}).forEach(([pName, pData]) => {
            if (pData.wcag22AA === 0) {
                remediations.sinceBaseline.allTimeCleanPages.push(pName);
            }
        });
    }

    return remediations;
}

/**
 * Display historical progress view in console without running full scan.
 */
function displayHistoryView(historyList) {
    console.log(`\n${colors.bright}${colors.cyan}══════════════════════════════════════════════════════════════════════════${colors.reset}`);
    console.log(`${colors.bright}            📈 SITE AUDIT HISTORICAL SCANS & REMEDIATION LEDGER           ${colors.reset}`);
    console.log(`${colors.bright}${colors.cyan}══════════════════════════════════════════════════════════════════════════${colors.reset}\n`);

    if (!historyList || historyList.length === 0) {
        console.log(`${colors.yellow}No scan history recorded yet.${colors.reset} Run ${colors.bright}npm run audit:self${colors.reset} to create baseline.`);
        return;
    }

    console.log(`${colors.bright}┌─────┬──────────────────────────┬─────────────┬─────────────┬─────────────┬─────────────┬────────────────────────┐${colors.reset}`);
    console.log(`${colors.bright}│ Run │ Date / Time              │ 🎯 WCAG AA  │ 🧠 COGA     │ 💡 Other    │ Total Issues│ Delta vs Previous      │${colors.reset}`);
    console.log(`${colors.bright}├─────┼──────────────────────────┼─────────────┼─────────────┼─────────────┼─────────────┼────────────────────────┤${colors.reset}`);

    historyList.forEach((h, idx) => {
        const runId = `#${h.scanNumber || idx + 1}`.padEnd(3);
        const dateStr = new Date(h.timestamp).toLocaleString().padEnd(24);
        const aaStr = String(h.wcag22AA).padStart(11);
        const cogaStr = String(h.coga).padStart(11);
        const otherStr = String(h.other).padStart(11);
        const totStr = String(h.total).padStart(11);

        let deltaStr = '🏁 Baseline             ';
        if (idx > 0) {
            const prev = historyList[idx - 1];
            const diff = h.wcag22AA - prev.wcag22AA;
            if (diff < 0) {
                deltaStr = `${colors.green}▼ ${Math.abs(diff)} fixed (${((diff / prev.wcag22AA) * 100).toFixed(1)}%)${colors.reset}`.padEnd(33);
            } else if (diff > 0) {
                deltaStr = `${colors.red}▲ +${diff} regressed${colors.reset}`.padEnd(33);
            } else {
                deltaStr = `${colors.gray}• 0 (unchanged)${colors.reset}`.padEnd(33);
            }
        }

        console.log(`│ ${runId} │ ${dateStr} │ ${aaStr} │ ${cogaStr} │ ${otherStr} │ ${totStr} │ ${deltaStr}│`);
    });

    console.log(`${colors.bright}└─────┴──────────────────────────┴─────────────┴─────────────┴─────────────┴─────────────┴────────────────────────┘${colors.reset}\n`);

    // Latest Run Remediations & Milestones
    const latest = historyList[historyList.length - 1];
    const baseline = historyList[0];
    const rem = computeRemediations(latest, historyList[historyList.length - 2], baseline);

    if (historyList.length > 1) {
        console.log(`${colors.bright}${colors.green}🏆 Remediations in Latest Run (Scan #${latest.scanNumber}):${colors.reset}`);
        if (rem.sincePrevious.fixedRules.length > 0) {
            rem.sincePrevious.fixedRules.forEach(f => {
                const scopeTag = f.isInScopeWcag22AA ? `${colors.green}[WCAG 2.2 AA]${colors.reset}` : `[Advisory]`;
                const statusTag = f.isFullyResolved 
                    ? `${colors.bright}${colors.green}RESOLVED TO 0!${colors.reset}` 
                    : `${colors.yellow}Reduced by ${f.reduction} (${f.prevCount} → ${f.currCount})${colors.reset}`;
                console.log(`  • ${scopeTag} ${colors.bright}\`${f.code}\`${colors.reset} (${f.refText}): ${statusTag}`);
            });
        } else {
            console.log(`  ${colors.dim}No rule violation reductions recorded in this run.${colors.reset}`);
        }

        if (rem.sincePrevious.cleanPages.length > 0) {
            console.log(`\n${colors.bright}${colors.cyan}🌟 Pages with 100% WCAG 2.2 AA Compliance (0 AA Violations):${colors.reset}`);
            rem.sincePrevious.cleanPages.forEach(p => {
                console.log(`  ✅ ${colors.bright}${p}${colors.reset}`);
            });
        }

        console.log(`\n${colors.bright}${colors.magenta}📊 Overall Progress Since Baseline (Scan #1):${colors.reset}`);
        const totalDiffAA = latest.wcag22AA - baseline.wcag22AA;
        const pctAA = baseline.wcag22AA > 0 ? ((totalDiffAA / baseline.wcag22AA) * 100).toFixed(1) : '0.0';
        console.log(`  • Net WCAG 2.2 AA Violations: ${baseline.wcag22AA} → ${latest.wcag22AA} (${colors.green}${totalDiffAA} violations / ${pctAA}%${colors.reset})`);
        console.log(`  • Fully Eliminated Rule Types: ${rem.sinceBaseline.allTimeResolvedRules.length} rule(s)`);
    }

    console.log(`\n${colors.dim}History file: ${HISTORY_PATH}${colors.reset}\n`);
}

async function auditPage(page, pageName, url, interactionLogs) {
    console.log(`\n${colors.cyan}▶ Auditing [${pageName}]${colors.reset} -> ${url}`);
    
    try {
        await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 20000 });
        await new Promise(r => setTimeout(r, 600)); // Allow hydration / charts / transitions to settle
    } catch (navErr) {
        console.warn(`${colors.yellow}⚠️ Navigation warning for ${url}: ${navErr.message}${colors.reset}`);
    }

    const pageResults = {
        name: pageName,
        url: page.url(),
        staticIssues: [],
        cogaIssues: [],
        heuristicIssues: []
    };

    // 1. Static (Axe WCAG) Scan
    try {
        const issues = await StaticScanner.run(page, { scanLog: [] });
        pageResults.staticIssues = issues.filter(i => !i.code?.startsWith('METRIC_'));
    } catch (e) {
        console.error(`  ${colors.red}✗ StaticScanner error:${colors.reset} ${e.message}`);
    }

    // 2. COGA / Neurodivergence Scan
    try {
        const issues = await CogaScanner.run(page, { scanLog: [] });
        pageResults.cogaIssues = issues.filter(i => !i.code?.startsWith('METRIC_'));
    } catch (e) {
        console.error(`  ${colors.red}✗ CogaScanner error:${colors.reset} ${e.message}`);
    }

    // 3. Heuristics Scan
    try {
        const issues = await HeuristicsScanner.run(page, interactionLogs, { scanLog: [] });
        pageResults.heuristicIssues = issues.filter(i => !i.code?.startsWith('METRIC_'));
    } catch (e) {
        console.error(`  ${colors.red}✗ HeuristicsScanner error:${colors.reset} ${e.message}`);
    }

    const total = pageResults.staticIssues.length + pageResults.cogaIssues.length + pageResults.heuristicIssues.length;
    console.log(`  ${colors.bright}Found ${total} total issue(s)${colors.reset} (Static: ${pageResults.staticIssues.length}, COGA/Neuro: ${pageResults.cogaIssues.length}, Heuristics: ${pageResults.heuristicIssues.length})`);

    return pageResults;
}

function generateMarkdownReport(results, baseUrl, historyList = []) {
    let md = `# Site Audit Self-Accessibility Report\n\n`;
    md += `**Date:** ${new Date().toISOString()}\n`;
    md += `**Target Host:** ${baseUrl}\n`;
    md += `**Standard Target:** **WCAG 2.2 Level AA** (Priority Highlighted)\n\n`;

    // Process all issues and enrich with WCAG Metadata
    let totalAll = 0;
    let totalWcag22AA = 0;
    let totalCoga = 0;
    let totalOther = 0;

    results.forEach(r => {
        r.enrichedIssues = [
            ...r.staticIssues.map(i => ({ ...i, engine: 'Static/Axe' })),
            ...r.cogaIssues.map(i => ({ ...i, engine: 'COGA/Neurodivergence' })),
            ...r.heuristicIssues.map(i => ({ ...i, engine: 'Heuristics' }))
        ].map(i => {
            const wcagMeta = resolveWcagReference(i);
            return {
                ...i,
                wcagMeta,
                impact: normalizeImpact(i.type)
            };
        });

        // Sort by Priority: WCAG 2.2 AA first (priorityScore ascending), then impact, then code
        r.enrichedIssues.sort((a, b) => {
            if (a.wcagMeta.priorityScore !== b.wcagMeta.priorityScore) {
                return a.wcagMeta.priorityScore - b.wcagMeta.priorityScore;
            }
            const impactWeight = { critical: 4, serious: 3, moderate: 2, minor: 1 };
            const diff = (impactWeight[b.impact] || 0) - (impactWeight[a.impact] || 0);
            if (diff !== 0) return diff;
            return (a.code || '').localeCompare(b.code || '');
        });

        r.enrichedIssues.forEach(i => {
            totalAll++;
            if (i.wcagMeta.isInScopeWcag22AA) totalWcag22AA++;
            else if (i.wcagMeta.category === 'COGA / Neurodivergence') totalCoga++;
            else totalOther++;
        });
    });

    // 1. Historical Progress Ledger
    if (historyList && historyList.length > 0) {
        md += `## 📈 Historical Progress & Remediation Trend\n\n`;
        md += `| Scan # | Date / Time | 🎯 WCAG 2.2 AA | 🧠 COGA / Neuro | 💡 Advisory / AAA | Total Issues | Net Delta (AA) |\n`;
        md += `| :---: | :--- | :---: | :---: | :---: | :---: | :---: |\n`;

        historyList.forEach((h, idx) => {
            const num = h.scanNumber || idx + 1;
            const dateStr = new Date(h.timestamp).toLocaleString();
            let deltaStr = '-';
            if (idx > 0) {
                const prev = historyList[idx - 1];
                const diff = h.wcag22AA - prev.wcag22AA;
                const pct = prev.wcag22AA > 0 ? ((diff / prev.wcag22AA) * 100).toFixed(1) : '0.0';
                if (diff < 0) deltaStr = `🟢 **${diff}** (${pct}%)`;
                else if (diff > 0) deltaStr = `🔴 **+${diff}** (Regressed)`;
                else deltaStr = `⚪ **0** (Unchanged)`;
            } else {
                deltaStr = `🏁 *Baseline*`;
            }

            md += `| **#${num}** | ${dateStr} | **${h.wcag22AA}** | ${h.coga} | ${h.other} | **${h.total}** | ${deltaStr} |\n`;
        });
        md += `\n`;

        // Remediated Rules Breakdown
        if (historyList.length > 1) {
            const latestRun = historyList[historyList.length - 1];
            const prevRun = historyList[historyList.length - 2];
            const baselineRun = historyList[0];
            const rem = computeRemediations(latestRun, prevRun, baselineRun);

            md += `### 🎉 Remediation Log (Scan #${latestRun.scanNumber})\n\n`;
            if (rem.sincePrevious.fixedRules.length > 0) {
                md += `#### Violations Fixed in This Scan\n`;
                rem.sincePrevious.fixedRules.forEach(f => {
                    const statusText = f.isFullyResolved 
                        ? `🎉 **Fully Resolved to 0** (was ${f.prevCount})` 
                        : `📉 Reduced by **${f.reduction}** (${f.prevCount} → **${f.currCount}**)`;
                    md += `- ✅ **\`${f.code}\`** (${f.refText}) — ${statusText}\n`;
                });
                md += `\n`;
            }

            if (rem.sincePrevious.cleanPages.length > 0) {
                md += `#### 🌟 100% WCAG 2.2 AA Compliant Views (0 AA Violations)\n`;
                rem.sincePrevious.cleanPages.forEach(p => {
                    md += `- 🏆 **${p}**\n`;
                });
                md += `\n`;
            }

            if (rem.sinceBaseline.allTimeResolvedRules.length > 0) {
                md += `#### 🏆 All-Time Eliminated Rules (Since Baseline)\n`;
                rem.sinceBaseline.allTimeResolvedRules.forEach(r => {
                    md += `- 🌟 **\`${r.code}\`** (${r.refText}) — **0** remaining (baseline had ${r.baselineCount})\n`;
                });
                md += `\n`;
            }
        }

        md += `---\n\n`;
    }

    md += `## Executive Summary\n\n`;
    md += `| Priority Category | Standards Covered | Total Occurrences | Status |\n`;
    md += `| :--- | :--- | :---: | :--- |\n`;
    md += `| **🎯 Priority 1: WCAG 2.2 Level A & AA** | WCAG 2.0 / 2.1 / 2.2 (Level A & AA) | **${totalWcag22AA}** | **Action Required for AA Compliance** |\n`;
    md += `| **🧠 Priority 2: COGA & Neurodivergence** | Cognitive Accessibility, Readability, Predictability | **${totalCoga}** | Usability & Neuro-Inclusion |\n`;
    md += `| **💡 Priority 3: Best Practice & Level AAA** | Enhanced Contrast (1.4.6), Landmark Structure | **${totalOther}** | Advisory / Best Practice |\n`;
    md += `| **Total Issues Across All Standards** | All Engines | **${totalAll}** | |\n\n`;

    md += `### Per-Page Summary Matrix\n\n`;
    md += `| Page | 🎯 WCAG 2.2 AA (Priority 1) | 🧠 COGA / Neuro (Priority 2) | 💡 Best Practice / AAA (Priority 3) | Total Issues |\n`;
    md += `| :--- | :---: | :---: | :---: | :---: |\n`;

    results.forEach(r => {
        const p1 = r.enrichedIssues.filter(i => i.wcagMeta.isInScopeWcag22AA).length;
        const p2 = r.enrichedIssues.filter(i => i.wcagMeta.category === 'COGA / Neurodivergence').length;
        const p3 = r.enrichedIssues.filter(i => !i.wcagMeta.isInScopeWcag22AA && i.wcagMeta.category !== 'COGA / Neurodivergence').length;
        const total = r.enrichedIssues.length;
        md += `| **${r.name}** (\`${new URL(r.url).pathname}\`) | **${p1}** | ${p2} | ${p3} | **${total}** |\n`;
    });
    md += `| **Total** | **${totalWcag22AA}** | **${totalCoga}** | **${totalOther}** | **${totalAll}** |\n\n`;

    md += `---\n\n## Detailed Findings by Page\n\n`;

    results.forEach(r => {
        md += `### ${r.name}\n`;
        md += `* **URL:** \`${r.url}\`\n\n`;

        if (r.enrichedIssues.length === 0) {
            md += `> ✅ **No accessibility violations detected on this page.**\n\n`;
            return;
        }

        // Group by Code / Rule
        const grouped = {};
        r.enrichedIssues.forEach(i => {
            const key = `[${i.engine}] ${i.code || 'UNKNOWN_RULE'}`;
            if (!grouped[key]) {
                grouped[key] = {
                    engine: i.engine,
                    code: i.code,
                    message: i.message,
                    impact: i.impact,
                    wcagMeta: i.wcagMeta,
                    occurrences: []
                };
            }
            grouped[key].occurrences.push({
                selector: i.selector || 'N/A',
                context: i.snippet || i.context || ''
            });
        });

        const groupedList = Object.values(grouped);
        groupedList.sort((a, b) => a.wcagMeta.priorityScore - b.wcagMeta.priorityScore);

        md += `| Scope | WCAG 2.2 Reference | Rule / Code | Impact | Engine | Occurrences |\n`;
        md += `| :--- | :--- | :--- | :--- | :--- | :---: |\n`;
        groupedList.forEach(g => {
            const scopeBadge = g.wcagMeta.isInScopeWcag22AA ? '🎯 **WCAG 2.2 AA**' : `💡 ${g.wcagMeta.category}`;
            md += `| ${scopeBadge} | **${g.wcagMeta.refText}** | \`${g.code}\` | **${g.impact}** | ${g.engine} | ${g.occurrences.length} |\n`;
        });
        md += `\n`;

        groupedList.forEach(g => {
            const scopePrefix = g.wcagMeta.isInScopeWcag22AA ? '🎯 [WCAG 2.2 AA]' : `[${g.wcagMeta.category}]`;
            md += `<details>\n<summary><b>${scopePrefix} ${g.wcagMeta.refText}</b> — <code>${g.code}</code> (${g.occurrences.length} instances - ${g.impact})</summary>\n\n`;
            md += `* **WCAG Criterion / Reference:** ${g.wcagMeta.refText} (${g.wcagMeta.level})\n`;
            md += `* **Impact Severity:** \`${g.impact}\`\n`;
            md += `* **Engine:** ${g.engine}\n`;
            md += `* **Rule Message:** ${g.message}\n\n`;
            md += `**Sample Selectors & Context:**\n`;
            g.occurrences.slice(0, 5).forEach((occ, idx) => {
                md += `${idx + 1}. \`${occ.selector}\`\n`;
                if (occ.context) {
                    const cleanContext = occ.context.split('|||')[0].trim();
                    if (cleanContext) {
                        md += `   \`\`\`html\n   ${cleanContext.substring(0, 200)}\n   \`\`\`\n`;
                    }
                }
            });
            if (g.occurrences.length > 5) {
                md += `*...and ${g.occurrences.length - 5} more instance(s).*\n`;
            }
            md += `\n</details>\n\n`;
        });
    });

    return md;
}

async function runSelfAudit() {
    // 1. Handle Clear History
    if (IS_CLEAR_HISTORY) {
        if (fs.existsSync(HISTORY_PATH)) {
            fs.unlinkSync(HISTORY_PATH);
            console.log(`${colors.green}✓ Historical audit log cleared at:${colors.reset} ${HISTORY_PATH}`);
        } else {
            console.log(`${colors.yellow}History log does not exist.${colors.reset}`);
        }
        return;
    }

    // 2. Handle History-View Only
    if (IS_HISTORY_VIEW) {
        const historyList = loadHistory();
        displayHistoryView(historyList);
        return;
    }

    const startTime = Date.now();
    console.log(`${colors.bright}${colors.magenta}══════════════════════════════════════════════════════════════════════════${colors.reset}`);
    console.log(`${colors.bright}          🚀 SITE AUDIT SELF-ACCESSIBILITY AUDIT RUNNER                   ${colors.reset}`);
    console.log(`${colors.bright}${colors.magenta}══════════════════════════════════════════════════════════════════════════${colors.reset}`);
    console.log(`Target:   ${colors.cyan}${BASE_URL}${colors.reset}`);
    console.log(`Standard: ${colors.green}WCAG 2.2 Level AA (Prioritized)${colors.reset}\n`);

    const browser = await puppeteer.launch({
        headless: IS_HEADLESS ? 'new' : false,
        args: [
            '--no-sandbox',
            '--disable-setuid-sandbox',
            '--disable-dev-shm-usage',
            '--disable-gpu',
            '--window-size=1280,900'
        ]
    });

    const page = await browser.newPage();
    await page.setViewport({ width: 1280, height: 900 });

    const interactionLogs = [];
    await HeuristicsScanner.setupInteractionObserver(page, interactionLogs);

    const auditResults = [];

    try {
        // Step 1: Login Page (Logged out state)
        const loginUrl = `${BASE_URL}/login.php`;
        const loginResult = await auditPage(page, 'Authentication (Login)', loginUrl, interactionLogs);
        auditResults.push(loginResult);

        // Attempt login if form is present
        const hasLoginForm = await page.$('form');
        if (hasLoginForm) {
            console.log(`\n${colors.dim}Attempting authentication to unlock internal views...${colors.reset}`);
            try {
                const usernameInput = await page.$('input[name="username"]');
                const passwordInput = await page.$('input[name="password"]');
                if (usernameInput && passwordInput) {
                    await usernameInput.type(USERNAME);
                    await passwordInput.type(PASSWORD);
                    await Promise.all([
                        page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 10000 }).catch(() => {}),
                        page.click('button[type="submit"]')
                    ]);
                    console.log(`${colors.green}✓ Authentication step completed.${colors.reset}`);
                }
            } catch (authErr) {
                console.warn(`${colors.yellow}Authentication attempt skipped/failed: ${authErr.message}${colors.reset}`);
            }
        }

        // Step 2: Global Dashboard
        const dashboardUrl = `${BASE_URL}/index.php`;
        const dashResult = await auditPage(page, 'Global Dashboard', dashboardUrl, interactionLogs);
        auditResults.push(dashResult);

        // Discover Site ID from dashboard links
        let siteId = await page.evaluate(() => {
            const siteLinks = Array.from(document.querySelectorAll('a[href*="/site/"]'));
            for (const a of siteLinks) {
                const match = a.getAttribute('href').match(/\/site\/(\d+)/) || a.getAttribute('href').match(/[\?&]id=(\d+)/);
                if (match) return match[1];
            }
            return '1';
        });
        console.log(`${colors.dim}Target Site ID for engine drilldowns: ${siteId}${colors.reset}`);

        // Step 3: Add Site Form / Settings
        const addSiteUrl = `${BASE_URL}/add_site.php`;
        auditResults.push(await auditPage(page, 'Add Site Form', addSiteUrl, interactionLogs));

        // Step 4: Admin Logs
        const logsUrl = `${BASE_URL}/admin_logs.php`;
        auditResults.push(await auditPage(page, 'Admin & System Logs', logsUrl, interactionLogs));

        // Step 5: Journeys Overview
        const journeysUrl = `${BASE_URL}/journeys.php`;
        auditResults.push(await auditPage(page, 'Journeys Management', journeysUrl, interactionLogs));

        // Step 6: Site Overview Dashboard
        const siteOverviewUrl = `${BASE_URL}/site/${siteId}/`;
        auditResults.push(await auditPage(page, 'Site Overview Dashboard', siteOverviewUrl, interactionLogs));

        // Step 7: Site Settings Form
        const siteSettingsUrl = `${BASE_URL}/site/settings.php?id=${siteId}`;
        auditResults.push(await auditPage(page, 'Site Settings Form', siteSettingsUrl, interactionLogs));

        // Step 8: Engine Section (COGA / Neurodivergence)
        const neuroUrl = `${BASE_URL}/site/${siteId}/neurodivergence/`;
        auditResults.push(await auditPage(page, 'Engine: Neurodivergence & COGA', neuroUrl, interactionLogs));

        // Step 9: Engine Section (Static / Axe)
        const staticUrl = `${BASE_URL}/site/${siteId}/static/`;
        auditResults.push(await auditPage(page, 'Engine: Static & WCAG AA', staticUrl, interactionLogs));

        // Step 10: Drill Down into Issue Details Page
        let issueDetailUrl = await page.evaluate((base, sId) => {
            const issueLink = document.querySelector('a[href*="details.php"], a[href*="/issues/"]');
            if (issueLink) return issueLink.href;
            return `${base}/site/issues/details.php?id=${sId}&code=color-contrast`;
        }, BASE_URL, siteId);
        auditResults.push(await auditPage(page, 'Issue Details Drilldown', issueDetailUrl, interactionLogs));

        // Step 11: Drill Down into Occurrence Page
        let occurrenceUrl = await page.evaluate((base, sId) => {
            const occLink = document.querySelector('a[href*="occurrence.php"]');
            if (occLink) return occLink.href;
            return `${base}/site/static/occurrence.php?id=${sId}&code=color-contrast`;
        }, BASE_URL, siteId);
        auditResults.push(await auditPage(page, 'Occurrence Detail Drilldown', occurrenceUrl, interactionLogs));

    } catch (globalErr) {
        console.error(`${colors.red}Execution error during self-audit:${colors.reset} ${globalErr.message}`);
    } finally {
        await browser.close();
    }

    const durationMs = Date.now() - startTime;

    // Load Existing History & Compute Metrics
    const historyList = loadHistory();

    const pageBreakdown = {};
    const ruleBreakdown = {};
    let currentWcag22AA = 0;
    let currentCoga = 0;
    let currentOther = 0;
    let currentTotal = 0;
    let criticalCount = 0;
    let seriousCount = 0;
    let moderateCount = 0;
    let minorCount = 0;

    auditResults.forEach(r => {
        const enriched = (r.enrichedIssues || []).length > 0 ? r.enrichedIssues : [
            ...r.staticIssues.map(i => ({ ...i, engine: 'Static/Axe' })),
            ...r.cogaIssues.map(i => ({ ...i, engine: 'COGA/Neurodivergence' })),
            ...r.heuristicIssues.map(i => ({ ...i, engine: 'Heuristics' }))
        ].map(i => ({ ...i, wcagMeta: resolveWcagReference(i), impact: normalizeImpact(i.type) }));

        r.enrichedIssues = enriched;

        const p1 = enriched.filter(i => i.wcagMeta.isInScopeWcag22AA).length;
        const p2 = enriched.filter(i => i.wcagMeta.category === 'COGA / Neurodivergence').length;
        const p3 = enriched.filter(i => !i.wcagMeta.isInScopeWcag22AA && i.wcagMeta.category !== 'COGA / Neurodivergence').length;
        const tot = enriched.length;

        pageBreakdown[r.name] = { 
            url: r.url, 
            wcag22AA: p1, 
            coga: p2, 
            other: p3, 
            total: tot 
        };

        currentWcag22AA += p1;
        currentCoga += p2;
        currentOther += p3;
        currentTotal += tot;

        enriched.forEach(i => {
            const c = i.code || 'UNKNOWN';
            if (i.impact === 'critical') criticalCount++;
            else if (i.impact === 'serious') seriousCount++;
            else if (i.impact === 'moderate') moderateCount++;
            else minorCount++;

            if (!ruleBreakdown[c]) {
                ruleBreakdown[c] = {
                    code: c,
                    refText: i.wcagMeta.refText,
                    level: i.wcagMeta.level,
                    isInScopeWcag22AA: i.wcagMeta.isInScopeWcag22AA,
                    count: 0,
                    pages: []
                };
            }
            ruleBreakdown[c].count++;
            if (!ruleBreakdown[c].pages.includes(r.name)) {
                ruleBreakdown[c].pages.push(r.name);
            }
        });
    });

    const previousRecord = historyList.length > 0 ? historyList[historyList.length - 1] : null;
    const baselineRecord = historyList.length > 0 ? historyList[0] : null;

    const runRecord = {
        scanNumber: historyList.length + 1,
        timestamp: new Date().toISOString(),
        durationMs,
        baseUrl: BASE_URL,
        wcag22AA: currentWcag22AA,
        coga: currentCoga,
        other: currentOther,
        total: currentTotal,
        impactSummary: {
            critical: criticalCount,
            serious: seriousCount,
            moderate: moderateCount,
            minor: minorCount
        },
        pageBreakdown,
        ruleBreakdown
    };

    // Calculate and attach remediation deltas
    const rem = computeRemediations(runRecord, previousRecord, baselineRecord);
    runRecord.remediations = rem;

    historyList.push(runRecord);
    saveHistory(historyList);

    // Generate Markdown Report
    let md = '';
    try {
        md = generateMarkdownReport(auditResults, BASE_URL, historyList);
        const logsDir = path.dirname(REPORT_PATH);
        if (!fs.existsSync(logsDir)) {
            fs.mkdirSync(logsDir, { recursive: true });
        }
        fs.writeFileSync(REPORT_PATH, md, 'utf8');
    } catch (wErr) {
        console.error(`${colors.red}Failed to write markdown report:${colors.reset} ${wErr.message}`);
    }

    // Print Rich Console Summary
    displayHistoryView(historyList);

    console.log(`\n${colors.bright}${colors.green}══════════════════════════════════════════════════════════════════════════${colors.reset}`);
    console.log(`${colors.bright}          CURRENT SCAN SUMMARY (Scan #${runRecord.scanNumber})             ${colors.reset}`);
    console.log(`${colors.bright}${colors.green}══════════════════════════════════════════════════════════════════════════${colors.reset}`);

    auditResults.forEach(r => {
        const p1 = r.enrichedIssues?.filter(i => i.wcagMeta.isInScopeWcag22AA).length || 0;
        const p2 = r.enrichedIssues?.filter(i => i.wcagMeta.category === 'COGA / Neurodivergence').length || 0;
        const p3 = r.enrichedIssues?.filter(i => !i.wcagMeta.isInScopeWcag22AA && i.wcagMeta.category !== 'COGA / Neurodivergence').length || 0;
        const pageTotal = r.enrichedIssues.length;
        const statusBadge = p1 === 0 ? `${colors.green}[0 AA - Clean!]${colors.reset}` : `${colors.yellow}[${p1} AA issues]${colors.reset}`;
        console.log(`• ${colors.bright}${r.name.padEnd(30)}${colors.reset} -> ${statusBadge} (${pageTotal} total: 🎯 AA: ${p1}, 🧠 COGA: ${p2}, 💡 Other: ${p3})`);
    });

    console.log(`--------------------------------------------------------------------------`);
    console.log(`${colors.bright}Summary by Priority Standard:${colors.reset}`);

    let deltaMsg = '';
    if (previousRecord) {
        const diffAA = currentWcag22AA - previousRecord.wcag22AA;
        if (diffAA < 0) deltaMsg = ` ${colors.green}(▼ ${Math.abs(diffAA)} resolved since previous scan!)${colors.reset}`;
        else if (diffAA > 0) deltaMsg = ` ${colors.red}(▲ +${diffAA} regressed)${colors.reset}`;
        else deltaMsg = ` ${colors.gray}(unchanged)${colors.reset}`;
    }

    console.log(`  🎯 ${colors.green}Priority 1: WCAG 2.2 Level A & AA:  ${currentWcag22AA}${colors.reset}${deltaMsg}`);
    console.log(`  🧠 Priority 2: COGA / Neurodivergence: ${currentCoga}`);
    console.log(`  💡 Priority 3: Best Practice & AAA:    ${currentOther}`);
    console.log(`\n${colors.green}✓ Detailed Markdown report saved at:${colors.reset} ${REPORT_PATH}`);
    console.log(`${colors.green}✓ Historical JSON log saved at:${colors.reset} ${HISTORY_PATH}`);
    console.log(`${colors.cyan}Tip:${colors.reset} Run ${colors.bright}npm run audit:history${colors.reset} anytime to inspect scan & remediation history.\n`);
}

runSelfAudit();
