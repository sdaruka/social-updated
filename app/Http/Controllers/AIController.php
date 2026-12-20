<?php

namespace App\Http\Controllers;

use App\Services\AI\AIServiceFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Exception;

class AIController extends Controller
{
    public function index()
    {
        return view('ai.index');
    }
    public function suggest(Request $request)
    {
        $request->validate([
            'type' => 'required|string',
            'context' => 'required|string|max:1000',
            'platform' => 'nullable|string',
            'tone' => 'nullable|string',
        ]);

        try {
            $service = AIServiceFactory::create();
        } catch (\Exception $e) {
            Log::error('AIServiceFactory Error: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }

        $prompt = $this->buildPrompt(
            $request->type,
            $request->context,
            $request->platform,
            $request->tone ?? 'professional'
        );

        // Log::info('AI Prompt', ['prompt' => $prompt]);

        $result = $service->generateContent($prompt);
        // DEBUG: Bypass AI
        // $result = ['success' => true, 'content' => "#debug #working #fixed ||| #hashtag2 #test ||| #hashtag3 #admin"];

        if (!$result['success']) {
            Log::error('AI Generation Failed', $result);
            return response()->json(['error' => $result['error'] ?? 'AI failed'], 500);
        }

        $content = trim($result['content']);
        
        // Log::info('RAW AI RESPONSE (All Types)', ['type' => $request->type, 'content' => $content]);

        /* =====================================================
         | FULL POST HANDLING (SAFE PARSER)
         |=====================================================*/
        if ($request->type === 'full_post') {

            // Log::info('RAW AI RESPONSE', ['content' => $content]);

            $blocks = preg_split('/\s*\|\|\|\s*/', $content);

            $suggestions = collect($blocks)->map(function ($block) {

                $bundle = [
                    'title' => null,
                    'content' => null,
                    'hashtags' => null,
                ];

                // Regex with optional markdown handling (**[TITLE]** or [TITLE])
                // and allowing loose whitespace
                preg_match('/(?:\*\*|)?\[TITLE\](?:\*\*|)?\s*(.*?)\s*(?:\*\*|)?\[\/TITLE\](?:\*\*|)?/si', $block, $m);
                if (!empty($m[1])) $bundle['title'] = trim($m[1]);

                preg_match('/(?:\*\*|)?\[CONTENT\](?:\*\*|)?\s*(.*?)\s*(?:\*\*|)?\[\/CONTENT\](?:\*\*|)?/si', $block, $m);
                if (!empty($m[1])) $bundle['content'] = trim($m[1]);

                preg_match('/(?:\*\*|)?\[HASHTAGS\](?:\*\*|)?\s*(.*?)\s*(?:\*\*|)?\[\/HASHTAGS\](?:\*\*|)?/si', $block, $m);
                if (!empty($m[1])) $bundle['hashtags'] = trim($m[1]);

                // Fallback: if strictly tags failed, try heuristics or just log
                if (!$bundle['title'] && !$bundle['content']) {
                     // Try to match "Title: ... Content: ..." format if AI disobeyed
                     if (preg_match('/Title:\s*(.*?)\s*Content:\s*(.*?)\s*Hashtags:\s*(.*)/si', $block, $m2)) {
                        $bundle['title'] = trim($m2[1]);
                        $bundle['content'] = trim($m2[2]);
                        $bundle['hashtags'] = trim($m2[3]);
                     }
                }

                return $bundle;
            })
            ->filter(fn ($b) => $b['title'] || $b['content'] || $b['hashtags'])
            ->values();

            return response()->json(['suggestions' => $suggestions]);
        }

        /* =====================================================
         | NON FULL_POST TYPES (GENERIC)
         |=====================================================*/
        $suggestions = collect(preg_split('/\s*\|\|\|\s*/', $content))
            ->map(function ($item) use ($request) {
                $item = trim($item);
                // cleanliness check
                if ($request->type === 'hashtags') {
                    // removing explicit numbering
                    $item = preg_replace('/^\d+[\.\)]\s*/', '', $item);
                    
                    // Unicode safe regex for hashtags
                    preg_match_all('/#\w+/u', $item, $matches);
                    if (!empty($matches[0])) {
                        return implode(' ', $matches[0]);
                    }
                    
                    // Fallback: If no hashtags found, return EMPTY to avoid showing random text/captions
                    Log::warning('AI returned invalid hashtag response', ['raw' => $item]);
                    return null;
                }
                return $item;
            })
            ->filter() // Removes null/empty values
            ->values();

        return response()->json(['suggestions' => $suggestions]);
    }
  protected function buildPrompt(
    string $type,
    string $context,
    ?string $platform = null,
    string $tone = 'professional',
    string $persona = 'general',
    bool $abTest = true,
    bool $complianceSafe = true
) {
    $platformName = strtolower($platform ?: 'social media');

    /* -------------------------------------------------
     | BRAND & KEYWORDS
     |-------------------------------------------------*/
    $brandInstruction = "
Brand reference:
- Website: https://bhumis.com
- Subtly reinforce brand credibility where natural.
- Do NOT sound promotional or salesy.
";

    $trendingKeywordsInstruction = "
Naturally weave in 1–2 relevant trending or high-performing keywords
related to the topic (e.g. growth, trends, viral, strategy, AI, handmade,
luxury, fashion, reels, content, reach, engagement).
Do NOT keyword-stuff.
";

    /* -------------------------------------------------
     | TONE
     |-------------------------------------------------*/
    $toneInstruction = match ($tone) {
        'witty' =>
            "Use witty, clever language with subtle humor. Avoid forced jokes.",
        'hype' =>
            "Use energetic, exciting language that builds curiosity and urgency. Emojis allowed but minimal.",
        'minimalist' =>
            "Use ultra-short, sharp sentences. No filler or fluff.",
        'friendly' =>
            "Use a warm, human, conversational tone.",
        default =>
            "Use a professional, confident, and authoritative business tone.",
    };

    /* -------------------------------------------------
     | PERSONA
     |-------------------------------------------------*/
    $personaInstruction = match ($persona) {
        'genz' =>
            "Target Gen Z users. Trend-aware, informal, scroll-stopping.",
        'millennial' =>
            "Target millennials. Relatable, benefit-focused, modern.",
        'business' =>
            "Target professionals and decision-makers. Focus on value and outcomes.",
        'creator' =>
            "Target content creators. Emphasize reach, growth, and engagement.",
        default =>
            "Target a broad general audience.",
    };

    /* -------------------------------------------------
     | PLATFORM RULES (FACEBOOK ADDED)
     |-------------------------------------------------*/
    $platformRules = match ($platformName) {
        'twitter', 'x' =>
            "Max 280 characters. Be concise and punchy.",

        'linkedin' =>
            "Professional tone. Avoid slang. Max 3 short lines. Value-driven.",

        'instagram' =>
            "Strong hook in the first line. Line breaks allowed. Emojis allowed but limited.",

        'tiktok' =>
            "First line must stop scrolling. Casual, creator-style tone allowed.",

        'youtube' =>
            "SEO-aware. Clear value proposition. Avoid misleading clickbait.",

        'facebook' =>
            "Conversational and story-driven.
             Encourage comments or discussion.
             Avoid hashtag stuffing (max 3–5 hashtags).
             Slightly longer text allowed.
             Must feel human, not promotional.",

        default =>
            "Keep content concise and platform-appropriate.",
    };

    /* -------------------------------------------------
     | COMPLIANCE
     |-------------------------------------------------*/
    $complianceRules = $complianceSafe
        ? "Avoid misleading claims, sensitive political or medical advice, and prohibited or copyrighted content."
        : "";

    /* -------------------------------------------------
     | A/B VARIANTS
     |-------------------------------------------------*/
    $abRule = $abTest
        ? "Each suggestion must take a different angle: emotional, logical, and curiosity-driven."
        : "All suggestions should follow the same strategic angle.";

    /* -------------------------------------------------
     | HARD OUTPUT RULES
     |-------------------------------------------------*/
    $rules = <<<RULES
You are a senior social media strategist and conversion-focused copywriter.

STRICT OUTPUT RULES (MANDATORY):
- Generate EXACTLY 3 suggestions
- Do NOT number, label, or explain
- Separate suggestions using ONLY: |||
- Do NOT add extra text outside suggestions
- Each suggestion must be unique and non-repetitive
- Optimize for engagement, clarity, and platform-native behavior

{$abRule}
{$platformRules}
{$complianceRules}
{$brandInstruction}
{$trendingKeywordsInstruction}
RULES;

    /* -------------------------------------------------
     | PROMPT TYPES
     |-------------------------------------------------*/
    return match ($type) {

        'title', 'youtube_title' =>
            "{$rules}
Write 3 scroll-stopping titles optimized for {$platformName}.
{$toneInstruction}
{$personaInstruction}
Topic: {$context}",

        'description', 'youtube_description', 'facebook_content', 'instagram_content', 'linkedin_content' =>
            "{$rules}
Write 3 high-engagement captions optimized for {$platformName}.
Include a natural hook and clear value.
{$toneInstruction}
{$personaInstruction}
Topic: {$context}",

        'facebook_hook' =>
            "{$rules}
Write 3 Facebook-specific hooks.
Each hook should encourage comments or shares naturally.
Avoid clickbait.
{$toneInstruction}
{$personaInstruction}
Topic: {$context}",

        'tiktok_caption' =>
            "{$rules}
Write 3 punchy TikTok captions.
Each must hook attention in the first line.
{$toneInstruction}
{$personaInstruction}
Topic: {$context}",

        'hashtags' =>
            "{$rules}
TASK: Generate 3 sets of hashtags for {$platformName} based on the content below.
Do NOT write a caption. Do NOT write sentences. ONLY output hashtags.
Context:
\"{$context}\"

Strictly return 3 sets separated by |||.",

        'video_hook' =>
            "{$rules}
Write 3 viral video hooks for the first 3 seconds.
They must instantly stop scrolling.
{$toneInstruction}
{$personaInstruction}
Topic: {$context}",

        'video_description' =>
            "{$rules}
Write 3 compelling video descriptions.
Each must include a soft call-to-action.
{$toneInstruction}
{$personaInstruction}
Topic: {$context}",

        'content_idea' =>
            "{$rules}
Generate 3 high-performing content ideas suitable for {$platformName}.
Each idea should be practical and engagement-driven.
{$toneInstruction}
{$personaInstruction}
Topic: {$context}",

        'full_post' =>
            "{$rules}
Write 3 complete social media post bundles optimized for {$platformName}.
Each bundle MUST include a TITLE, a CONTENT (caption), and a set of HASHTAGS.

You MUST use this EXACT format for each of the 3 suggestions:
[TITLE] Catchy Title Here [/TITLE]
[CONTENT] Full descriptive caption/content here [/CONTENT]
[HASHTAGS] #hashtags #here [/HASHTAGS]

Separate the 3 bundles with |||. 
Do NOT use any other labels or text.
{$toneInstruction}
{$personaInstruction}
Topic: {$context}",

        default =>
            "{$rules}
Generate 3 creative suggestions optimized for {$platformName}.
{$toneInstruction}
{$personaInstruction}
Topic: {$context}",
    };
}

}