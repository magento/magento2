<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Customer\Model\RegistrationBenefits;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Reduces registration benefits copy to formatting-only HTML.
 */
class Sanitizer
{
    private const ALLOWED_TAGS = 'p,br,ul,ol,li,strong,em';

    /**
     * Any "<" that does not open or close a bare allowed tag.
     */
    private const UNSAFE_MARKUP = '#<(?!/?(?:p|br|ul|ol|li|strong|em)\s*/?>)#i';

    /**
     * @var HTMLPurifier|null
     */
    private ?HTMLPurifier $purifier = null;

    /**
     * Strip every tag and attribute except the allowed formatting tags.
     *
     * @param string $html
     * @return string
     */
    public function sanitize(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        return trim($this->getPurifier()->purify($html));
    }

    /**
     * Return the value unchanged when it already has only bare allowed tags, otherwise sanitize it.
     *
     * Values saved through the Admin are sanitized on save and take the cheap path. Values set
     * elsewhere (app/etc/config.php, env.php, direct DB writes) still go through the purifier.
     *
     * @param string $html
     * @return string
     */
    public function ensureSafe(string $html): string
    {
        $html = trim($html);

        return preg_match(self::UNSAFE_MARKUP, $html) === 0 ? $html : $this->sanitize($html);
    }

    /**
     * Build the purifier on first use only.
     *
     * @return HTMLPurifier
     */
    private function getPurifier(): HTMLPurifier
    {
        if ($this->purifier === null) {
            $config = HTMLPurifier_Config::createDefault();
            $config->set('HTML.Allowed', self::ALLOWED_TAGS);
            $config->set('Cache.DefinitionImpl', null);
            $this->purifier = new HTMLPurifier($config);
        }

        return $this->purifier;
    }
}
