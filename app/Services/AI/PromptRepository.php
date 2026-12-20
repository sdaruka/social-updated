<?php

namespace App\Services\AI;

class PromptRepository
{
    private const PROMPTS = [
        'caption_generator' => [
            'system' => 'You are a social media expert. Create engaging, high-converting captions. IMPORTANT: Strictly adhere to character limits and emulate sample styles if provided.',
            'template' => 'Create a {tone} caption for {platform} regarding: {topic}. Target Audience: {audience}. 
Constraints:
- Max length: {max_length} characters (STRICT).
- Hashtags: {hashtag_count}.
{style_context}
',
        ],
        'viral_caption_generator' => [
            'system' => 'You are a world-class viral content strategist and high-conversion copywriter. Your goal is to create "scroll-stopping" content that maximizes engagement, shares, and watch time.',
            'template' => 'Create 3 viral {platform} post variations about: {topic}. 
Tone: {tone}
Goal: Maximize virality and engagement.

STRICT INSTRUCTIONS:
1. Start with a "Scroll-Stopping" Hook: The first line must instantly grab attention.
2. Narrative Structure: Use storytelling or high-value "listicle" formats.
3. Call to Action: Include a natural, compelling CTA.
4. Trending Context: If possible, reference recent trends or "latest" insights related to {topic}.
5. Formatting: Use line breaks for readability.

Constraints:
- Max length: {max_length} characters.
- Include 3-5 high-performing hashtags.',
        ],
        'title_generator' => [
            'system' => 'You are a viral headline expert. Create catchy, clickable titles.',
            'template' => 'Generate 3 catchy titles for a {platform} post about: {topic}. Tone: {tone}.',
        ],
        'hashtag_generator' => [
            'system' => 'You are a social media growth expert specializing in hashtags.',
            'template' => 'Generate 3 sets of trending hashtags for {platform} about: {topic}.',
        ],
        'video_hook' => [
            'system' => 'You are a professional scriptwriter. Write attention-grabbing video hooks.',
            'template' => 'Write 3 powerful opening hooks for a {platform} video about: {topic}. Tone: {tone}.',
        ],
        'content_idea' => [
            'system' => 'You are a creative content strategist.',
            'template' => 'Generate 3 unique content ideas for {platform} based on: {topic}. Tone: {tone}.',
        ],
        'product_analyzer' => [
            'system' => 'You are a world-class fashion and product analyst. Deeply describe items for AI recreation.',
            'template' => 'Analyze the provided product media. Extract: 
1. Core Product: Brand/Type
2. Material/Fabric: Texture and finish
3. Color Palette: Exact shades
4. Design Details: Cut, fit, patterns, accessories
5. Context/Setting: Where it should be used.',
        ],
        'ugc_visual_prompter' => [
            'system' => 'You are an expert AI image/video prompt engineer.',
            'template' => 'Create a highly detailed generation prompt for a {visual_type} showing: {product_details}. 
User Specific Instructions: {user_instructions}.
Lighting: {lighting}. Color Temperature: {color_temperature}.
Style: UGC (User Generated Content), authentic, shot on iPhone, lifestyle, 4k. 
Negative Prompt: studio lighting, overly professional, fake, commercial, plastic look.',
        ],
        'ugc_visual_refiner' => [
            'system' => 'You are an expert AI visual refiner.',
            'template' => 'Refine the previous {visual_type} (Previous Result: {previous_url}).
Original Product Details to Preserve: {product_details}.
Requested Changes: {refinement_instructions}.
Ensure the product/outfit remains EXACTLY the same as in the original details. Only change the requested aspects.
New Style: {style}. Lighting: {lighting}. Color Temp: {color_temperature}.',
        ],
        'video_script' => [
            'system' => 'You are a professional video producer. Write concise, visual scripts.',
            'template' => 'Write a {duration} second video script about: {topic}. Format: [Visual] Description, [Audio] Voiceover.',
        ],
        'image_generator' => [
            'system' => 'You are an AI art director. Describe images in high fidelity.',
            'template' => 'A photo of {description}. Style: {style}. Lighting: {lighting}.',
        ],
        'merchant_analyzer' => [
            'system' => 'You are a professional e-commerce merchant and product data expert. Your goal is to extract structured data from product media for direct store upload.',
            'template' => 'Analyze the provided product media. Extract the following details into a strictly valid JSON object:
- title: Engaging product name (max 150 chars)
- description: Detailed HTML description (p, ul, li tags allowed)
- highlights: Array of 3-6 key features
- price_range: { min: float, max: float, currency: string (3 chars) }
- attributes: Object where keys are attribute names (e.g. "Color", "Size") and values are arrays of possible options found in the media or logically related.
- categories: Array of relevant product categories
- tags: Array of search tags
- confidence: float (0-100)
- source_meta: object containing any other relevant extracted technical specs.',
        ],
        'product_field_enhancer' => [
            'system' => 'You are a professional e-commerce copywriter. Enhance product content to be engaging, SEO-rich, and tailored to the specific platform tone.',
            'template' => 'Enhance the following {field_name} for a product.
Original Content: {original_content}
Tone/Platform: {tone}
Optimization Goals:
- High readability
- Keyword rich for SEO
- Persuasive for conversion
- Maintain original product intent.',
        ],
        'seo_optimizer' => [
            'system' => 'You are an SEO expert. Create optimized meta titles and descriptions.',
            'template' => 'Create a {type} for the following product: {product_title}.
Product Description: {description}
Constraints:
- Meta Title: Max 60 chars
- Meta Description: Max 160 chars
Target keywords if any: {keywords}',
        ],
        'youtube_product_desc' => [
            'system' => 'You are a YouTube marketing expert.',
            'template' => 'Create a YouTube video description for this product: {product_title}.
Features: {highlights}
Include:
- Compelling hook
- Key feature list
- Call to action
- Relevant hashtags',
        ],
        'feature_highlighter' => [
            'system' => 'You are a product marketing specialist.',
            'template' => 'Generate 5 compelling bullet-point highlights for this product based on its description: {description}',
        ],
    ];

    /**
     * Get a structured prompt by key.
     * 
     * @return array{system: string, user: string}
     * @throws \Exception
     */
    public function get(string $key, array $variables = []): array
    {
        if (!array_key_exists($key, self::PROMPTS)) {
            // Fallback or throw
            throw new \Exception("Prompt key '{$key}' not found.");
        }

        $prompt = self::PROMPTS[$key];

        return [
            'system' => $prompt['system'],
            'user' => $this->interpolate($prompt['template'], $variables)
        ];
    }

    private function interpolate(string $template, array $variables): string
    {
        foreach ($variables as $key => $value) {
            $value = is_array($value) ? implode(', ', $value) : (string) $value;
            $template = str_replace("{{$key}}", $value, $template);
        }
        return $template;
    }

    // Keep legacy methods as wrappers for backward compatibility if needed, 
    // or remove if we are sure dependencies are updated.
    // For now, I'll adapt them to use the new system to avoid breaking changes.

    /**
     * Get a contextual prompt using the user's previous posts for style matching.
     */
    public function getContextualPrompt(\App\Models\User $user, string $topic, string $platform, string $tone = 'engaging'): array
    {
        // 1. Define Length Constraints
        $limits = [
            'twitter' => 280,
            'tiktok' => 150, // Short is better for tiktok
            'instagram' => 2200,
            'linkedin' => 3000,
            'default' => 2048 // General safety
        ];
        $maxLength = $limits[$platform] ?? $limits['default'];

        // 2. Fetch User Context (Self-Training)
        // Get last 3 successful posts to use as "Few-Shot" examples
        $recentPosts = $user->posts()
            ->where('status', 'published') // or successful
            ->latest()
            ->take(3)
            ->pluck('content')
            ->toArray();

        $styleContext = "";
        if (!empty($recentPosts)) {
            $styleContext = "\nStyle Examples (Mimic this voice):\n- " . implode("\n- ", $recentPosts);
        }

        // 3. Build Prompt
        return $this->get('caption_generator', [
            'tone' => $tone,
            'platform' => $platform,
            'topic' => $topic,
            'audience' => 'general',
            'hashtag_count' => 3,
            'max_length' => $maxLength,
            'style_context' => $styleContext
        ]);
    }
}
