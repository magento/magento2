<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

namespace Magento\Framework\App\Response\HeaderProvider;

/**
 * Adds a Permissions-Policy header to HTTP responses to restrict
 * browser features such as camera, microphone and geolocation
 * for the store and embedded content.
 */
class PermissionsPolicy extends AbstractHeaderProvider
{
    /** Deployment config key for the permissions-policy header value */
    const DEPLOYMENT_CONFIG_PERMISSIONS_POLICY = 'permissions-policy';

    /**
     * Default header value. Payment and fullscreen are deliberately
     * left alone so checkout and video embeds keep working.
     */
    const DEFAULT_VALUE = 'accelerometer=(), bluetooth=(), camera=(), display-capture=(), '
        . 'geolocation=(), gyroscope=(), magnetometer=(), microphone=(), midi=(), serial=(), usb=()';

    /**
     * Permissions-Policy header name
     *
     * @var string
     */
    protected $headerName = 'Permissions-Policy';

    /**
     * Permissions-Policy header value
     *
     * @var string
     */
    protected $headerValue;

    /**
     * @param string $permissionsPolicy Header value, or an empty string
     *                                  or "disabled" to send no header
     */
    public function __construct($permissionsPolicy = self::DEFAULT_VALUE)
    {
        $this->headerValue = is_string($permissionsPolicy) ? trim($permissionsPolicy) : '';
    }

    /**
     * Whether the header should be attached to the response
     *
     * @return bool
     */
    public function canApply()
    {
        return $this->headerValue !== ''
            && strtolower($this->headerValue) !== 'disabled'
            && strpos($this->headerValue, "\r") === false
            && strpos($this->headerValue, "\n") === false;
    }
}
