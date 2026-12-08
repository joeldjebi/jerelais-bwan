<?php

namespace App\Domain\Auth\Support;

use App\Domain\Auth\Data\PhoneNumber;
use InvalidArgumentException;

/**
 * Règles du code de vérification (MOB-01), dont le code fixe transitoire.
 *
 * Tant qu'aucun fournisseur de SMS réel n'est branché (pilotes « log », « mailpit » ou « none »), le code est
 * toujours 1234 (DEFAULT_FIXED_CODE) : aucun SMS n'est envoyé. Dès qu'un vrai fournisseur est configuré, le code
 * redevient aléatoire et part par SMS. OTP_FIXED_CODE permet d'imposer un autre code fixe, ou de le désactiver
 * avec « off » ; OTP_FIXED_CODE_NUMBERS le restreint à une liste de numéros. Toute personne connaissant le code
 * et un numéro peut se connecter à ce compte : mesure de transition, signalée par jerelais:check-production.
 *
 * Comptes de test des stores (App Store, Google Play) : les numéros de OTP_REVIEW_NUMBERS, et eux seuls, se
 * connectent avec OTP_REVIEW_CODE, sans SMS, y compris avec un vrai fournisseur de SMS. Indépendant du code fixe.
 */
class OtpPolicy
{
    public const string DEFAULT_FIXED_CODE = '1234';

    /** Pilotes qui n'envoient aucun vrai SMS. */
    public const array SIMULATED_SMS_DRIVERS = ['log', 'mailpit', 'none'];

    public static function hasRealSmsGateway(): bool
    {
        return ! in_array(config('jerelais.sms.driver'), self::SIMULATED_SMS_DRIVERS, true);
    }

    public static function fixedCodeFor(PhoneNumber $phone): ?string
    {
        if (($reviewCode = self::reviewCodeFor($phone)) !== null) {
            return $reviewCode;
        }

        $code = self::fixedCode();

        if ($code === null) {
            return null;
        }

        $numbers = self::parseNumbers((string) config('jerelais.otp.fixed_code_numbers'));

        return $numbers === [] || in_array($phone->e164, $numbers, true) ? $code : null;
    }

    /**
     * Code des comptes de test des stores si ce numéro en fait partie, sinon null.
     */
    public static function reviewCodeFor(PhoneNumber $phone): ?string
    {
        $code = self::reviewCode();

        return $code !== null && in_array($phone->e164, self::reviewNumbers(), true) ? $code : null;
    }

    /**
     * @return list<string> numéros des comptes de test des stores, au format international (+225…)
     */
    public static function reviewNumbers(): array
    {
        return self::parseNumbers((string) config('jerelais.otp.review_numbers'));
    }

    public static function isFixedCodeEnabled(): bool
    {
        return self::fixedCode() !== null;
    }

    /**
     * Longueur du code attendu pour ce numéro (celle du code fixe s'il s'applique).
     */
    public static function lengthFor(?PhoneNumber $phone): int
    {
        $fixed = $phone === null ? null : self::fixedCodeFor($phone);

        return $fixed !== null ? strlen($fixed) : (int) config('jerelais.otp.length');
    }

    /**
     * @return array{0: int, 1: int} longueurs minimale et maximale acceptées à la vérification
     */
    public static function acceptedLengths(): array
    {
        $lengths = [(int) config('jerelais.otp.length')];

        foreach ([self::fixedCode(), self::reviewNumbers() === [] ? null : self::reviewCode()] as $fixed) {
            if ($fixed !== null) {
                $lengths[] = strlen($fixed);
            }
        }

        return [min($lengths), max($lengths)];
    }

    private static function fixedCode(): ?string
    {
        $code = trim((string) config('jerelais.otp.fixed_code'));

        if (in_array(strtolower($code), ['off', 'none', 'false'], true)) {
            return null;
        }

        if ($code === '') {
            return self::hasRealSmsGateway() ? null : self::DEFAULT_FIXED_CODE;
        }

        if (preg_match('/^\d{4,8}$/', $code) !== 1) {
            throw new InvalidArgumentException('OTP_FIXED_CODE doit contenir de 4 à 8 chiffres.');
        }

        return $code;
    }

    private static function reviewCode(): ?string
    {
        $code = trim((string) config('jerelais.otp.review_code'));

        if ($code === '') {
            return null;
        }

        if (preg_match('/^\d{4,8}$/', $code) !== 1) {
            throw new InvalidArgumentException('OTP_REVIEW_CODE doit contenir de 4 à 8 chiffres.');
        }

        return $code;
    }

    /**
     * @return list<string> numéros au format international (+225…)
     */
    private static function parseNumbers(string $list): array
    {
        $numbers = [];

        foreach (explode(',', $list) as $raw) {
            $phone = PhoneNumber::tryParse(trim($raw));

            if ($phone !== null) {
                $numbers[] = $phone->e164;
            }
        }

        return $numbers;
    }
}
