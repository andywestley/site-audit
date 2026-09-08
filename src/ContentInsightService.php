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
}
