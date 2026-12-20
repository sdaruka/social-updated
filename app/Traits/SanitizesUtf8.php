<?php

namespace App\Traits;

trait SanitizesUtf8
{
    /**
     * Ensure a string is valid UTF-8, scrubbing malformed characters.
     *
     * @param string|null $string
     * @return string
     */
    protected function scrubUtf8(?string $string): string
    {
        if (is_null($string) || $string === '') {
            return '';
        }

        // 1. mb_convert_encoding is good for general scrubbing
        $scrubbed = mb_convert_encoding($string, 'UTF-8', 'UTF-8');

        // 2. Extra safety: Strip remaining non-UTF-8 bytes if any 
        // using preg_replace with the 'u' (unicode) modifier. 
        // If a string contains invalid UTF-8, preg_match/replace with /u will return null or false.
        if (preg_replace('/./u', '', $scrubbed) === null) {
            // If invalid, fallback to iconv which is very good at ignoring bad bytes
            $converted = iconv('UTF-8', 'UTF-8//IGNORE', $string);
            $scrubbed = is_string($converted) ? $converted : '';
        }

        return $scrubbed;
    }

    /**
     * Recursively sanitize an array or object's string values.
     *
     * @param mixed $data
     * @return mixed
     */
    protected function sanitizeDataUtf8($data)
    {
        if (is_string($data)) {
            return $this->scrubUtf8($data);
        }

        // Handle Eloquent Collections
        if ($data instanceof \Illuminate\Support\Collection) {
            $data = $data->toArray();
        }

        // Handle Eloquent Models
        if ($data instanceof \Illuminate\Database\Eloquent\Model) {
            $data = $data->toArray();
        }

        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = $this->sanitizeDataUtf8($value);
            }
            return $data;
        }

        if (is_object($data)) {
            // For general objects, we sanitize public properties
            foreach (get_object_vars($data) as $property => $value) {
                $data->$property = $this->sanitizeDataUtf8($value);
            }
            return $data;
        }

        return $data;
    }
}
