<?php

namespace App\Services\AI;

interface AIServiceInterface
{
    /**
     * Generate content from the AI provider.
     *
     * @param string $prompt
     * @return array
     */
    public function generateContent(string $prompt);

    /**
     * Generate an image based on a prompt.
     *
     * @param string $prompt
     * @param array $options
     * @return array
     */
    public function generateImage(string $prompt, array $options = []);

    /**
     * Generate a video based on a prompt.
     *
     * @param string $prompt
     * @param array $options
     * @return array
     */
    public function generateVideo(string $prompt, array $options = []);

    /**
     * Analyze media (image/video) and extract information.
     *
     * @param string $mediaPath
     * @param string $prompt
     * @return array
     */
    public function analyzeMedia(string $mediaPath, string $prompt);

    /**
     * Fetch available models from the provider.
     *
     * @return array
     */
    public function getModels();
}
