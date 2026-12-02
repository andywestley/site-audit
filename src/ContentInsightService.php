<?php
namespace App;

/**
 * ContentInsightService
 * Handles dynamic rendering of explanations, remediation steps, and suggestions
 * for NLP Content Quality insights.
 */
class ContentInsightService {

    /**
     * Get a human-readable title for the content issue.
     * 
     * @param string $code
     * @param array $metadata
     * @return string
     */
    public function getTitle(string $code, array $metadata): string {
        $actual = $metadata['actual'] ?? '';
        switch ($code) {
            case 'coga-passive':
                return 'Use active voice where possible';
            case 'coga-simplify':
                return $actual ? "Simplify complex vocabulary: \"$actual\"" : 'Simplify complex vocabulary';
            case 'coga-equality':
                return $actual ? "Use inclusive language instead of \"$actual\"" : 'Use inclusive and sensitive language';
            case 'coga-readability':
                return 'Review complex sentence structure';
            case 'coga-cliches':
                return $actual ? "Avoid cliché: \"$actual\"" : 'Avoid clichés to improve clarity';
            case 'coga-intensify':
                return $actual ? "Avoid filler word: \"$actual\"" : 'Avoid weak, mitigating, or filler wording';
            case 'coga-overuse':
                return $actual ? "Avoid repetitive word: \"$actual\"" : 'Avoid repetitive use of the same word';
            case 'coga-profane':
                return 'Remove inappropriate or profane language';
            case 'reading-level-high':
                return 'Reading level exceeds lower secondary education level';
            case 'language-mismatch':
                return 'Declared language does not match detected text language';
            default:
                return 'Content quality recommendation';
        }
    }

    /**
     * Get the detailed explanation of the issue.
     * 
     * @param string $code
     * @param array $metadata
     * @param string $fallbackExplanation
     * @return string
     */
    public function getExplanation(string $code, array $metadata, string $fallbackExplanation = ''): string {
        switch ($code) {
            case 'coga-passive':
                return 'Rephrase the sentence using the active voice to make your writing more direct, engaging, and easier to scan.';
            case 'coga-simplify':
                return 'Simple, common words help users with cognitive disabilities, non-native speakers, and general readers comprehend your content faster.';
            case 'coga-equality':
                return 'Inclusive language respects diversity, avoids assumptions, and ensures your content resonates positively with all audience groups.';
            case 'coga-readability':
                return $fallbackExplanation ?: 'This sentence has complex structure (e.g. it is too long, contains too many clauses, or relies on brackets/parentheses), which reduces readability.';
            case 'coga-cliches':
                return 'Clichés are overused expressions that can feel unprofessional or lose meaning, particularly for international audiences or screen readers.';
            case 'coga-intensify':
                return 'Hedges, filler words, and intensifiers (like "literally", "very", "basically") weaken the impact of your statements. Removing them makes your copy more authoritative.';
            case 'coga-overuse':
                return 'This word is used repeatedly across the page. Varying key vocabulary or using synonyms makes copy more engaging and accessible.';
            case 'coga-profane':
                return 'The copy contains words or phrases that may be perceived as inappropriate, offensive, or unprofessional for a general audience.';
            case 'reading-level-high':
                $grade = $metadata['grade'] ?? '?';
                return "This content requires a higher reading grade level (Flesch-Kincaid Grade $grade). WCAG 3.1.5 recommends providing a simplified version or summary for texts above a lower secondary education level.";
            case 'language-mismatch':
                $declared = strtoupper($metadata['declared'] ?? 'unknown');
                $detected = strtoupper($metadata['detected'] ?? 'unknown');
                return "The declared HTML lang attribute ($declared) does not match the language detected in the text content ($detected). This mismatch prevents screen readers from pronouncing words correctly.";
            default:
                return $fallbackExplanation ?: 'Review this section of content to improve readability and cognitive accessibility.';
        }
    }

    /**
     * Get actionable remediation guidance for the content issue.
     * 
     * @param string $code
     * @param array $metadata
     * @param string $fallbackRemediation
     * @return string
     */
    public function getRemediation(string $code, array $metadata = [], string $fallbackRemediation = ''): string {
        switch ($code) {
            case 'coga-passive':
                return 'Rephrase sentences using active voice (subject + verb + object) so it is clear who is performing the action.';
            case 'coga-simplify':
                $actual = $metadata['actual'] ?? '';
                $expected = $metadata['expected'] ?? [];
                if (!empty($expected)) {
                    $options = implode('", "', array_slice($expected, 0, 3));
                    return "Replace \"$actual\" with a simpler alternative such as \"$options\".";
                }
                return 'Replace complex or specialized words with familiar, everyday alternatives.';
            case 'coga-equality':
                $actual = $metadata['actual'] ?? '';
                $expected = $metadata['expected'] ?? [];
                if (!empty($expected)) {
                    $options = implode('", "', array_slice($expected, 0, 3));
                    return "Replace non-inclusive term \"$actual\" with a respectful alternative such as \"$options\".";
                }
                return 'Substitute non-inclusive terms with unbiased, gender-neutral, and respectful language.';
            case 'coga-readability':
                return 'Shorten long sentences, break compound clauses into separate sentences, and remove unnecessary parentheses or nested clauses.';
            case 'coga-cliches':
                $actual = $metadata['actual'] ?? '';
                return $actual 
                    ? "Replace the cliché \"$actual\" with clear, direct, and literal phrasing."
                    : 'Replace clichés and idioms with direct, literal phrasing that is easily understood by all readers.';
            case 'coga-intensify':
                $actual = $metadata['actual'] ?? '';
                return $actual 
                    ? "Remove filler word or intensifier \"$actual\" to make the message more direct and authoritative."
                    : 'Remove filler words, hedges, and weak intensifiers to keep statements crisp and authoritative.';
            case 'coga-overuse':
                $actual = $metadata['actual'] ?? '';
                return $actual
                    ? "Use synonyms or rephrase nearby sentences to avoid repetitive use of \"$actual\"."
                    : 'Use synonyms or rephrase adjacent sentences to avoid repeating the same word.';
            case 'coga-profane':
                return 'Remove or replace sensitive, offensive, or inappropriate language with professional terminology.';
            case 'reading-level-high':
                return 'Simplify vocabulary and sentence structure to achieve a reading level suitable for lower secondary education, or provide an executive summary.';
            case 'language-mismatch':
                $detected = $metadata['detected'] ?? '';
                if ($detected) {
                    return "Update the HTML root tag lang attribute to match the detected language: <html lang=\"$detected\">.";
                }
                return 'Update the HTML <html lang="..."> attribute to accurately reflect the primary written language of the page content.';
            default:
                return $fallbackRemediation ?: 'Review and update content structure, vocabulary, and phrasing to improve clarity and cognitive accessibility.';
        }
    }

    /**
     * Get dynamic suggestions/options for the user.
     * 
     * @param string $code
     * @param array $metadata
     * @param string $htmlSnippet
     * @return array
     */
    public function getSuggestions(string $code, array $metadata, string $htmlSnippet): array {
        switch ($code) {
            case 'coga-passive':
                $sentence = $metadata['sentence'] ?? $htmlSnippet;
                $passivePhrase = $metadata['passivePhrase'] ?? '';
                $actual = $metadata['actual'] ?? '';
                return $this->getActiveVoiceSuggestions($sentence, $passivePhrase, $actual);
            
            case 'coga-simplify':
                $actual = $metadata['actual'] ?? '';
                $expected = $metadata['expected'] ?? [];
                if (!empty($expected)) {
                    $suggestions = [];
                    foreach ($expected as $exp) {
                        $suggestions[] = "Consider using \"$exp\" instead of \"$actual\"";
                    }
                    return $suggestions;
                }
                return ["Simplify this word or use a simpler alternative."];
                
            case 'coga-equality':
                $actual = $metadata['actual'] ?? '';
                $expected = $metadata['expected'] ?? [];
                if (!empty($expected)) {
                    $suggestions = [];
                    foreach ($expected as $exp) {
                        $suggestions[] = "Consider using inclusive option \"$exp\" instead of \"$actual\"";
                    }
                    return $suggestions;
                }
                return ["Rephrase using gender-neutral or inclusive language."];
                
            case 'coga-readability':
                return [
                    "Split the sentence into two or more shorter sentences.",
                    "Remove parenthetical statements or brackets if possible.",
                    "Simplify complex conjunctions and clarify the main subject."
                ];
                
            case 'coga-cliches':
                $actual = $metadata['actual'] ?? '';
                return [
                    $actual ? "Replace cliché \"$actual\" with direct, literal language." : "Replace this cliché with direct language."
                ];
                
            case 'coga-intensify':
                $actual = $metadata['actual'] ?? '';
                return [
                    $actual ? "Remove the word \"$actual\" to make the statement stronger and more direct." : "Remove weak filler words.",
                    "Rephrase to focus on active, specific verbs."
                ];
                
            case 'coga-overuse':
                $actual = $metadata['actual'] ?? '';
                return [
                    $actual ? "Consider using a synonym for \"$actual\" to vary your vocabulary." : "Use synonyms to avoid repetitive wording.",
                    "Review whether all occurrences across the page are necessary."
                ];
                
            case 'coga-profane':
                $actual = $metadata['actual'] ?? '';
                return [
                    $actual ? "Remove or replace the word \"$actual\" to maintain a professional tone." : "Remove inappropriate words."
                ];
                
            case 'reading-level-high':
                $grade = $metadata['grade'] ?? null;
                $suggestions = [
                    "Simplify vocabulary by using more common words.",
                    "Shorten sentences and reduce complex clauses."
                ];
                if ($grade && $grade > 12) {
                    $suggestions[] = "Add a simplified summary or bullet-point digest at the top of the section.";
                }
                return $suggestions;
                
            case 'language-mismatch':
                $detected = strtolower($metadata['detected'] ?? '');
                if ($detected) {
                    return [
                        "Update the <html lang=\"$detected\"> attribute to match the text language.",
                        "If the page has mixed languages, wrap foreign sections in tags with their own lang attributes (e.g. <span lang=\"$detected\">...</span>)."
                    ];
                }
                return ["Update the HTML lang attribute to match the primary language of the text."];

            default:
                return [];
        }
    }

    /**
     * Core Active Voice Restructuring Helpers
     */
    private function getActiveVoiceSuggestions(string $sentence, string $passivePhrase, string $participle): array {
        if (!$sentence || !$passivePhrase || !$participle) {
            return [];
        }
        
        $passiveIndexInSentence = mb_stripos($sentence, $passivePhrase);
        if ($passiveIndexInSentence === false) {
            return [];
        }
        
        $beforePart = mb_substr($sentence, 0, $passiveIndexInSentence);
        $afterPart = mb_substr($sentence, $passiveIndexInSentence + mb_strlen($passivePhrase));
        
        $pastTenseMap = [
            'written' => 'wrote',
            'built' => 'built',
            'given' => 'gave',
            'created' => 'created',
            'taken' => 'took',
            'done' => 'did',
            'made' => 'made',
            'seen' => 'saw',
            'chosen' => 'chose',
            'broken' => 'broke',
            'driven' => 'drove',
            'eaten' => 'ate',
            'known' => 'knew',
            'shown' => 'showed',
            'stated' => 'stated',
            'used' => 'used',
            'found' => 'found',
            'produced' => 'produced',
            'delivered' => 'delivered',
            'completed' => 'completed',
            'developed' => 'developed'
        ];
        
        $activeVerb = $pastTenseMap[strtolower($participle)] ?? strtolower($participle);
        $subject = $this->getActiveVoiceSubject($beforePart);
        
        if (preg_match('/^by\s+([A-Za-z0-9\s\'-]+)/i', trim($afterPart), $byMatch)) {
            $fullMatchedString = $byMatch[1];
            $words = preg_split('/\s+/', $fullMatchedString);
            $agentWords = [];
            
            $stopWords = [
                'to', 'for', 'in', 'at', 'on', 'with', 'by', 'from', 'about', 'against', 'through', 'during', 'before', 'after', 'above', 'below',
                'and', 'but', 'or', 'so', 'yet',
                'which', 'that', 'who', 'whom', 'whose',
                'very', 'extremely', 'actually', 'basically', 'really', 'quite', 'too', 'rather', 'somewhat', 'fairly', 'just', 'soon',
                'is', 'are', 'was', 'were', 'be', 'been', 'being', 'am', 'will', 'would', 'shall', 'should', 'can', 'could', 'may', 'might', 'must', 'has', 'have', 'had', 'do', 'does', 'did',
                'contains', 'contain', 'includes', 'include', 'shows', 'show', 'represents', 'represent', 
                'requires', 'require', 'needs', 'need', 'wants', 'want', 'makes', 'make', 'creates', 'create',
                'files', 'file', 'helps', 'help', 'provides', 'provide', 'uses', 'use', 'says', 'say', 
                'thinks', 'think', 'believes', 'believe', 'finds', 'find', 'takes', 'take', 'gives', 'give',
                'goes', 'go', 'comes', 'come'
            ];
            
            for ($i = 0; $i < count($words); $i++) {
                $cleanWord = preg_replace('/[^a-z]/i', '', strtolower($words[$i]));
                if (in_array($cleanWord, $stopWords)) {
                    break;
                }
                $agentWords[] = $words[$i];
            }
            
            $agent = trim(implode(' ', $agentWords));
            if ($agent) {
                $result = '"' . $agent . ' ' . $activeVerb . ' ' . mb_strtolower($subject) . '"';
                $result = '"' . ucfirst(mb_substr($result, 1, -1)) . '"';
                return [$result];
            }
        }
        
        $cleanSubject = strtolower($subject) === 'it' ? 'it' : $subject;
        return [
            '"We ' . $activeVerb . ' ' . $cleanSubject . '"',
            '"They ' . $activeVerb . ' ' . $cleanSubject . '"'
        ];
    }

    private function getActiveVoiceSubject(string $beforePart): string {
        $boundaries = [
            'and', 'but', 'or', 'so', 'yet', 'for', 'nor', 'although', 'because', 'since', 'unless', 'while', 'whereas',
            'that', 'which', 'who', 'whom', 'whose',
            'in', 'at', 'on', 'with', 'by', 'from', 'about', 'against', 'through', 'during', 'before', 'after', 'above', 'below', 'to',
            'is', 'are', 'was', 'were', 'be', 'been', 'being', 'am', 'will', 'would', 'shall', 'should', 'can', 'could', 'may', 'might', 'must', 'has', 'have', 'had', 'do', 'does', 'did',
            'became', 'become', 'seems', 'seem', 'looks', 'look'
        ];
        
        $words = preg_split('/\s+/', trim($beforePart));
        $subjectWords = [];
        
        for ($i = count($words) - 1; $i >= 0; $i--) {
            $rawWord = $words[$i];
            $cleanWord = preg_replace('/[^a-z]/i', '', strtolower($rawWord));
            $hasPunctuation = preg_match('/[,;.:!?\'"]/', $rawWord);
            
            if (in_array($cleanWord, $boundaries) || $hasPunctuation) {
                if (count($subjectWords) === 0 && in_array($cleanWord, ['that', 'which', 'who', 'whom'])) {
                    continue;
                }
                break;
            }
            
            array_unshift($subjectWords, $rawWord);
        }
        
        return count($subjectWords) > 0 ? trim(implode(' ', $subjectWords)) : 'it';
    }

    /**
     * Map NLP issue codes to rule scopes.
     * 
     * @param string $code
     * @return string
     */
    public function getScopeForCode(string $code): string {
        return match ($code) {
            'coga-equality' => 'equality',
            'coga-simplify' => 'simplify',
            'coga-profane' => 'profane',
            'coga-cliches' => 'cliches',
            'coga-intensify' => 'intensify',
            'coga-overuse' => 'overuse',
            default => 'all'
        };
    }

    /**
     * Get human-friendly label for rule scope.
     * 
     * @param string $scope
     * @return string
     */
    public function getScopeLabel(string $scope): string {
        return match ($scope) {
            'equality' => 'Inclusive Language',
            'simplify' => 'Plain Language / Complex Words',
            'profane' => 'Profanity',
            'cliches' => 'Clichés & Idioms',
            'intensify' => 'Filler Words & Intensifiers',
            'overuse' => 'Word Overuse',
            'all' => 'Global / All Rules',
            default => ucfirst($scope)
        };
    }

    /**
     * Extract flagged term, explanation, and suggestions from an issue's context and message.
     * 
     * @param string $context
     * @param string $message
     * @return array ['word' => string, 'reason' => string, 'expected' => array]
     */
    public function extractFlaggedTerm(string $context, string $message = ''): array {
        $word = '';
        $expected = [];
        $reason = $context ?: $message;

        // 1. Structured ||| format
        if (str_contains($context, '|||')) {
            $parts = explode('|||', $context);
            $snippet = $parts[0] ?? '';
            $reason = !empty($parts[1]) ? $parts[1] : $reason;
            if (!empty($parts[2])) {
                $meta = json_decode($parts[2], true);
                if (is_array($meta)) {
                    if (!empty($meta['actual'])) $word = trim((string)$meta['actual']);
                    if (!empty($meta['expected'])) $expected = (array)$meta['expected'];
                }
            }
            if (!$word && $snippet && strlen($snippet) < 40 && !str_contains($snippet, "\n")) {
                $word = trim(strip_tags($snippet));
            }
        }

        // 2. Format: (Found: "word")
        if (!$word && preg_match('/\(Found:\s*"([^"]+)"\)/i', $context, $m)) {
            $word = trim($m[1]);
        }

        // 3. Format: Unexpected `word`
        if (!$word && preg_match('/`([^`]+)`/', $context, $m)) {
            $word = trim($m[1]);
        }

        // Clean trailing (Found: "...") from reason text
        $reasonClean = preg_replace('/\s*\(Found:\s*"[^"]+"\)\s*$/i', '', $reason);
        if (!$reasonClean) {
            $reasonClean = $message ?: 'Flagged by content quality checks.';
        }

        // Extract suggestions from reason text if empty
        if (empty($expected)) {
            if (preg_match('/use\s+([^()]+?)\s+instead/i', $context, $m)) {
                $candidates = preg_split('/,\s*|\s+or\s+/', trim($m[1]));
                foreach ($candidates as $c) {
                    $c = trim($c, " `\"'");
                    if ($c) $expected[] = $c;
                }
            } elseif (preg_match('/in somes? cases?\s+([^()]+?)\s+may be better/i', $context, $m)) {
                $candidates = preg_split('/,\s*|\s+or\s+/', trim($m[1]));
                foreach ($candidates as $c) {
                    $c = trim($c, " `\"'");
                    if ($c) $expected[] = $c;
                }
            }
        }

        return [
            'word' => $word,
            'reason' => $reasonClean,
            'expected' => array_values(array_unique($expected))
        ];
    }

    /**
     * Parse raw site content whitelist into standardized array of ['word' => ..., 'scopes' => [...]].
     * 
     * @param string|null $raw
     * @return array
     */
    public function parseWhitelist(?string $raw): array {
        if (empty($raw)) return [];
        $decoded = json_decode($raw, true);
        $result = [];
        if (is_array($decoded)) {
            foreach ($decoded as $item) {
                if (is_string($item) && trim($item) !== '') {
                    $result[] = ['word' => trim($item), 'scopes' => ['all']];
                } elseif (is_array($item) && !empty($item['word'])) {
                    $scopes = !empty($item['scopes']) && is_array($item['scopes']) ? array_values(array_unique($item['scopes'])) : ['all'];
                    $result[] = ['word' => trim($item['word']), 'scopes' => $scopes];
                }
            }
        } else {
            $words = array_filter(array_map('trim', preg_split('/[,\r\n]+/', $raw)));
            foreach ($words as $w) {
                $result[] = ['word' => $w, 'scopes' => ['all']];
            }
        }
        return $result;
    }

    /**
     * Get comprehensive summary of unique flagged words across a site.
     * 
     * @param \PDO $pdo
     * @param int $siteId
     * @param array $filters
     * @return array ['total_unique' => int, 'total_occurrences' => int, 'flagged_count' => int, 'approved_count' => int, 'terms' => array]
     */
    public function getFlaggedTermsForSite(\PDO $pdo, int $siteId, array $filters = []): array {
        // 1. Fetch site allowlist
        $stmtSite = $pdo->prepare("SELECT content_whitelist FROM sites WHERE id = ?");
        $stmtSite->execute([$siteId]);
        $rawWhitelist = $stmtSite->fetchColumn();
        $whitelist = $this->parseWhitelist($rawWhitelist ?: '');

        // Build quick lookup map: lowercase word => scopes array
        $whitelistMap = [];
        foreach ($whitelist as $entry) {
            $whitelistMap[strtolower($entry['word'])] = $entry['scopes'];
        }

        // 2. Fetch all NLP word issues for site
        $targetCodes = ['coga-equality', 'coga-simplify', 'coga-profane', 'coga-cliches', 'coga-overuse', 'coga-intensify'];
        $inCodes = implode(',', array_fill(0, count($targetCodes), '?'));
        $sql = "
            SELECT i.id, i.page_id, i.code, i.message, i.context, i.status, p.url
            FROM issues i
            JOIN pages p ON i.page_id = p.id
            WHERE p.site_id = ?
            AND i.code IN ($inCodes)
            AND i.status IN ('active', 'needs_review')
            ORDER BY i.id ASC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge([$siteId], $targetCodes));
        $issues = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // 3. Aggregate unique words
        $termsMap = [];
        foreach ($issues as $iss) {
            $extracted = $this->extractFlaggedTerm($iss['context'] ?? '', $iss['message'] ?? '');
            $word = $extracted['word'];
            if (!$word) continue;

            $code = $iss['code'];
            $scope = $this->getScopeForCode($code);
            $key = strtolower($word) . '|' . $code;

            if (!isset($termsMap[$key])) {
                $termsMap[$key] = [
                    'key' => $key,
                    'word' => $word,
                    'word_lower' => strtolower($word),
                    'code' => $code,
                    'scope' => $scope,
                    'scope_label' => $this->getScopeLabel($scope),
                    'reason' => $extracted['reason'],
                    'expected' => $extracted['expected'],
                    'occurrences' => 0,
                    'pages' => [],
                    'sample_snippets' => [],
                    'issue_ids' => [],
                    'status' => 'flagged',
                    'approved_scopes' => []
                ];
            }

            $termsMap[$key]['occurrences']++;
            $pageUrl = $iss['url'] ?? '';
            if ($pageUrl && !isset($termsMap[$key]['pages'][$pageUrl])) {
                $termsMap[$key]['pages'][$pageUrl] = [
                    'url' => $pageUrl,
                    'page_id' => (int)$iss['page_id']
                ];
            }
            if (count($termsMap[$key]['sample_snippets']) < 3 && !empty($iss['context'])) {
                $termsMap[$key]['sample_snippets'][] = $iss['context'];
            }
            if (count($termsMap[$key]['issue_ids']) < 20) {
                $termsMap[$key]['issue_ids'][] = (int)$iss['id'];
            }
        }

        // 4. Check approval status for each aggregated term
        foreach ($termsMap as $key => &$term) {
            $wLower = $term['word_lower'];
            if (isset($whitelistMap[$wLower])) {
                $term['approved_scopes'] = $whitelistMap[$wLower];
                if (in_array('all', $whitelistMap[$wLower]) || in_array($term['scope'], $whitelistMap[$wLower])) {
                    $term['status'] = 'approved';
                }
            }
        }
        unset($term);

        // 5. Also include already-approved words from whitelist that have 0 active issues
        foreach ($whitelist as $entry) {
            $w = $entry['word'];
            $wLower = strtolower($w);
            $entryScopes = $entry['scopes'];

            // Check if this word already exists in termsMap for its scope
            $foundInTerms = false;
            foreach ($termsMap as $t) {
                if ($t['word_lower'] === $wLower) {
                    $foundInTerms = true;
                    break;
                }
            }

            if (!$foundInTerms) {
                $firstScope = $entryScopes[0] ?? 'all';
                $code = match ($firstScope) {
                    'equality' => 'coga-equality',
                    'simplify' => 'coga-simplify',
                    'profane' => 'coga-profane',
                    'cliches' => 'coga-cliches',
                    'intensify' => 'coga-intensify',
                    'overuse' => 'coga-overuse',
                    default => 'coga-simplify'
                };
                $key = $wLower . '|' . $code;
                $termsMap[$key] = [
                    'key' => $key,
                    'word' => $w,
                    'word_lower' => $wLower,
                    'code' => $code,
                    'scope' => $firstScope,
                    'scope_label' => $this->getScopeLabel($firstScope),
                    'reason' => 'Configured in site allowed terms (allowlist).',
                    'expected' => [],
                    'occurrences' => 0,
                    'pages' => [],
                    'sample_snippets' => [],
                    'issue_ids' => [],
                    'status' => 'approved',
                    'approved_scopes' => $entryScopes
                ];
            }
        }

        // Convert pages array to indexed list
        $resultTerms = array_values($termsMap);
        foreach ($resultTerms as &$rt) {
            $rt['pages_count'] = count($rt['pages']);
            $rt['pages'] = array_values($rt['pages']);
        }
        unset($rt);

        // Sort: Flagged first, then by occurrences descending, then word ascending
        usort($resultTerms, function($a, $b) {
            if ($a['status'] !== $b['status']) {
                return $a['status'] === 'flagged' ? -1 : 1;
            }
            if ($a['occurrences'] !== $b['occurrences']) {
                return $b['occurrences'] <=> $a['occurrences'];
            }
            return strcasecmp($a['word'], $b['word']);
        });

        // Compute summary metrics
        $totalOccurrences = 0;
        $flaggedCount = 0;
        $approvedCount = 0;
        foreach ($resultTerms as $t) {
            $totalOccurrences += $t['occurrences'];
            if ($t['status'] === 'approved') {
                $approvedCount++;
            } else {
                $flaggedCount++;
            }
        }

        return [
            'total_unique' => count($resultTerms),
            'total_occurrences' => $totalOccurrences,
            'flagged_count' => $flaggedCount,
            'approved_count' => $approvedCount,
            'terms' => $resultTerms
        ];
    }
}
