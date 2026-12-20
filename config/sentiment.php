<?php

return [
    'positive_weight' => (int) env('SENTIMENT_POS_WEIGHT', 1),
    'negative_weight' => (int) env('SENTIMENT_NEG_WEIGHT', -1),

    'positive_words' => [
        'love', 'great', 'awesome', 'amazing', 'perfect', 'nice', 'good', 'best',
        'thanks', 'thank you', 'excellent', 'wonderful', 'cool', 'liked',
    ],
    'negative_words' => [
        'bad', 'worst', 'hate', 'terrible', 'awful', 'poor', 'angry', 'disappointed',
        'scam', 'fake', 'broken', 'refund',
    ],
];
