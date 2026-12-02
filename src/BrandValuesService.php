<?php
namespace App;

/**
 * BrandValuesService
 * Handles dynamic rendering of explanations, titles, and suggestions
 * for brand value alignment and resonance recommendations.
 */
class BrandValuesService {

    /**
     * Get a human-readable title for the brand value occurrence.
     * 
     * @param array $metadata
     * @param string $type ('recommendation' or 'info')
     * @return string
     */
    public function getTitle(array $metadata, string $type): string {
        $category = $metadata['category'] ?? 'Brand Value';
        $matchString = $metadata['matchString'] ?? $metadata['actual'] ?? '';
        
        if ($type === 'recommendation' || ($metadata['isExpanded'] ?? false)) {
            return $matchString 
                ? "Brand Value Upgrade Option: Swap \"$matchString\"" 
                : "Brand Value Upgrade Option for $category";
        }
        
        return $matchString 
            ? "Resonates with Brand Value: $category (\"$matchString\")" 
            : "Resonates with Brand Value: $category";
    }

    /**
     * Get the detailed explanation of the brand resonance/opportunity.
     * 
     * @param array $metadata
     * @return string
     */
    public function getExplanation(array $metadata): string {
        $matchString = $metadata['matchString'] ?? $metadata['actual'] ?? '';
        $primaryTerm = $metadata['primaryTerm'] ?? 'Value';
        $isExpanded = $metadata['isExpanded'] ?? false;
        
        if ($isExpanded) {
            return "Opportunity: The word \"$matchString\" is a synonym or upgrade option. Consider swapping it with your core brand term \"$primaryTerm\" to strengthen alignment and clarity.";
        }
        
        return "Resonance: The word \"$matchString\" strongly aligns with your core brand guidelines.";
    }

    /**
     * Get dynamic suggestions/options for the brand value issue.
     * 
     * @param array $metadata
     * @return array
     */
    public function getSuggestions(array $metadata): array {
        $matchString = $metadata['matchString'] ?? $metadata['actual'] ?? '';
        $primaryTerm = $metadata['primaryTerm'] ?? 'Value';
        $category = $metadata['category'] ?? 'Brand Value';
        $isExpanded = $metadata['isExpanded'] ?? false;
        
        if ($isExpanded && $matchString && $primaryTerm) {
            return [
                "Swap \"$matchString\" for your core brand value term \"$primaryTerm\" to improve alignment for the \"$category\" value."
            ];
        }
        
        return [];
    }
}
