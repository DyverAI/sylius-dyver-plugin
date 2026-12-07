<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Catalog\Upsert;

use Dyver\SyliusDyverPlugin\Scalar;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Intl\Locales;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\ConstraintViolationInterface;

/** Says why the store refused a product in words a merchant reads, instead of a validator property path. */
final class RefusalReason
{
    private const FIELDS = [
        'code' => 'code',
        'name' => 'name',
        'slug' => 'slug',
        'description' => 'description',
        'shortDescription' => 'short description',
        'metaKeywords' => 'meta keywords',
        'metaDescription' => 'meta description',
    ];

    public static function from(ConstraintViolationInterface $violation): string
    {
        $path = $violation->getPropertyPath();
        $locale = null;
        $subject = 'product';
        if (1 === preg_match('/^(variants\[\d+\]\.)?translations\[([^\]]+)\]\.(\w+)$/', $path, $match)) {
            $subject = '' === $match[1] ? 'product' : 'variant';
            $locale = $match[2];
            $field = $match[3];
        } elseif (1 === preg_match('/^variants\[\d+\]\.(\w+)$/', $path, $match)) {
            $subject = 'variant';
            $field = $match[1];
        } else {
            $field = $path;
        }
        $label = self::FIELDS[$field] ?? strtolower((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $field));
        $where = null === $locale ? '' : ' in ' . (Locales::exists($locale) ? Locales::getName($locale, 'en') : $locale);
        $value = $violation->getInvalidValue();

        return match ($violation->getCode()) {
            UniqueEntity::NOT_UNIQUE_ERROR => \is_scalar($value)
                ? sprintf('Another %s already uses the %s "%s"%s.', $subject, $label, $value, $where)
                : sprintf('Another %s already uses this %s%s.', $subject, $label, $where),
            NotBlank::IS_BLANK_ERROR => ucfirst(sprintf('%s%s is required.', $label, $where)),
            Length::TOO_LONG_ERROR => ucfirst(sprintf(
                '%s%s is longer than the store allows (%s characters).',
                $label,
                $where,
                Scalar::string($violation->getParameters()['{{ limit }}'] ?? '?'),
            )),
            Length::TOO_SHORT_ERROR => ucfirst(sprintf(
                '%s%s is shorter than the store allows (%s characters).',
                $label,
                $where,
                Scalar::string($violation->getParameters()['{{ limit }}'] ?? '?'),
            )),
            default => '' === $label ? (string) $violation->getMessage() : ucfirst(sprintf('%s%s: %s', $label, $where, $violation->getMessage())),
        };
    }
}
