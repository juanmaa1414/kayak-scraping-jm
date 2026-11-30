<?php

declare(strict_types=1);

namespace App\Services\Parsing;

use App\DTOs\Airport;
use App\DTOs\Carrier;
use App\DTOs\Flight;
use App\DTOs\FlightsResult;
use App\Exceptions\Scraping\UnparseableFlightContentException;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMNode;
use DOMXPath;

/**
 * Normalizes Kayak's rendered results page into the API's flight DTOs.
 *
 * Kayak's markup is generated and its CSS class names are not stable, so the
 * parser leans on semantic attributes (`aria-label`, `title`) and on the
 * structural relationship between a result card and its legs. Result cards
 * that are not flights or cannot be fully parsed are skipped; if no complete
 * flight card remains, the whole parse fails.
 */
final class KayakHtmlParser
{
    private const RESULT_CARD_XPATH = '//div[starts-with(@aria-label, "Result item ")]';

    private const NON_FLIGHT_CARRIER_PATTERN = '/\b(?:train|bus|ferry|coach|rail)\b/i';

    private const BLOCKED_MARKERS = [
        'captcha',
        'unusual traffic',
        'access denied',
        'please verify you are a human',
        'cf-challenge',
        'px-captcha',
        'press & hold',
    ];

    public function __construct(
        private readonly string $providerName,
    ) {}

    public function parse(string $html): FlightsResult
    {
        $this->ensurePageIsUsable($html);

        [$departureDate, $returnDate] = $this->extractSearchDates($html);
        $currency = $this->extractCurrencyCode($html);
        [$decimalSeparator, $thousandsSeparator] = $this->extractNumberSeparators($html);

        $xpath = $this->createXPath($html);
        $cards = $xpath->query(self::RESULT_CARD_XPATH);

        if ($cards === false || $cards->length === 0) {
            throw $this->unparseable('The page contains no flight result cards.');
        }

        $flights = [];

        foreach ($cards as $card) {
            try {
                $cardFlights = $this->parseCard(
                    xpath: $xpath,
                    card: $card,
                    departureDate: $departureDate,
                    returnDate: $returnDate,
                    currency: $currency,
                    decimalSeparator: $decimalSeparator,
                    thousandsSeparator: $thousandsSeparator,
                );
            } catch (UnparseableFlightContentException) {
                // A single malformed or unexpected card must not discard the
                // valid flights rendered on the rest of the page.
                continue;
            }

            $flights = [...$flights, ...$cardFlights];
        }

        if ($flights === []) {
            throw $this->unparseable('No complete flight legs could be parsed from the page.');
        }

        return new FlightsResult($flights);
    }

    private function ensurePageIsUsable(string $html): void
    {
        if (trim($html) === '') {
            throw $this->unparseable('The provider returned an empty page.');
        }

        foreach (self::BLOCKED_MARKERS as $marker) {
            if (stripos($html, $marker) === false) {
                continue;
            }

            throw $this->unparseable('The provider returned a blocked or captcha page.');
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function extractSearchDates(string $html): array
    {
        $pattern = '~/flights/[A-Z]{3}-[A-Z]{3}/(\d{4}-\d{2}-\d{2})/(\d{4}-\d{2}-\d{2})~';

        if (preg_match($pattern, $html, $matches) !== 1) {
            throw $this->unparseable('The page does not expose the searched dates.');
        }

        return [$matches[1], $matches[2]];
    }

    private function extractCurrencyCode(string $html): string
    {
        $pattern = '/"currency"\s*:\s*\{\s*"code"\s*:\s*"([A-Z]{3})"/';

        if (preg_match($pattern, $html, $matches) === 1) {
            return $matches[1];
        }

        throw $this->unparseable('The page does not expose a currency code.');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function extractNumberSeparators(string $html): array
    {
        $decimalSeparator = '.';
        $thousandsSeparator = ',';

        if (preg_match('/"decimalSeparator"\s*:\s*"([^"]+)"/', $html, $matches) === 1) {
            $decimalSeparator = $matches[1];
        }

        if (preg_match('/"thousandsSeparator"\s*:\s*"([^"]+)"/', $html, $matches) === 1) {
            $thousandsSeparator = $matches[1];
        }

        return [$decimalSeparator, $thousandsSeparator];
    }

    private function createXPath(string $html): DOMXPath
    {
        $document = new DOMDocument;

        $previousErrorHandling = libxml_use_internal_errors(true);
        // loadHTML assumes ISO-8859-1 when the document does not declare its
        // encoding early enough, which mangles accented city names.
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorHandling);

        return new DOMXPath($document);
    }

    /**
     * @return list<Flight>
     */
    private function parseCard(
        DOMXPath $xpath,
        DOMNode $card,
        string $departureDate,
        string $returnDate,
        string $currency,
        string $decimalSeparator,
        string $thousandsSeparator,
    ): array {
        $legs = $xpath->query(
            './/li[contains(concat(" ", normalize-space(@class), " "), " hJSA-item ")]',
            $card,
        );

        // Advertisements use the same card container but carry no flight legs.
        if ($legs === false || $legs->length === 0) {
            return [];
        }

        if ($this->isNonFlightCard($xpath, $card)) {
            return [];
        }

        $priceText = $this->firstNodeText(
            $xpath,
            './/div[contains(@class, "nrc6-price-section")]//div[contains(@class, "e2GB-price-text")]',
            $card,
        );

        if ($priceText === null) {
            throw $this->unparseable('A result card is missing its price.');
        }

        $price = $this->parsePrice($priceText, $decimalSeparator, $thousandsSeparator);
        $flights = [];

        for ($legIndex = 0; $legIndex < $legs->length; $legIndex++) {
            $leg = $legs->item($legIndex);

            if ($leg === null) {
                continue;
            }

            $legDate = $legIndex === 0 ? $departureDate : $returnDate;

            $flights[] = $this->parseLeg(
                xpath: $xpath,
                leg: $leg,
                legDate: $legDate,
                price: $price,
                currency: $currency,
            );
        }

        return $flights;
    }

    private function isNonFlightCard(DOMXPath $xpath, DOMNode $card): bool
    {
        $labels = $xpath->query('.//input[starts-with(@aria-label, "Leg ")]', $card);

        if ($labels === false) {
            return false;
        }

        foreach ($labels as $labelNode) {
            if ($this->isNonFlightLegLabel(trim($labelNode->getAttribute('aria-label')))) {
                return true;
            }
        }

        return false;
    }

    private function isNonFlightLegLabel(string $label): bool
    {
        if (preg_match('/^Leg \d+:\s*(?<carrier>.+?),\s*[A-Z]{3}\s/i', $label, $matches) !== 1) {
            return false;
        }

        $carrier = trim($matches['carrier']);

        return preg_match(self::NON_FLIGHT_CARRIER_PATTERN, $carrier) === 1;
    }

    private function parseLeg(
        DOMXPath $xpath,
        DOMNode $leg,
        string $legDate,
        int|float $price,
        string $currency,
    ): Flight {
        $label = $this->legLabel($xpath, $leg);
        $legData = $this->matchLegLabel($label);

        $durationText = $this->requiredText(
            $xpath,
            './/div[contains(@class, "xdW8")]//div[contains(@class, "vmXl")]',
            $leg,
            'duration',
        );
        $stopsText = $this->requiredText(
            $xpath,
            './/div[contains(@class, "JWEO")]//div[contains(@class, "vmXl")]',
            $leg,
            'stop count',
        );

        $cities = $this->airportCities($xpath, $leg);
        $carrierCode = $this->carrierCode($xpath, $leg);
        $arrivalDayOffset = $this->arrivalDayOffset($xpath, $leg);

        $departure = $this->parseDateTime($legDate, $legData['departure']);
        $arrival = $this->parseDateTime($legDate, $legData['arrival']);

        if ($arrivalDayOffset > 0) {
            $arrival = $arrival->addDays($arrivalDayOffset);
        }

        $origin = new Airport(code: $legData['origin'], city: $cities['origin']);
        $destination = new Airport(code: $legData['destination'], city: $cities['destination']);
        $marketingCarrier = new Carrier(code: $carrierCode, name: $legData['carrier']);

        // Kayak's results cards do not expose a separate operating carrier;
        // when it is absent the marketing carrier is also the operating one.
        $operatingCarrier = new Carrier(code: $carrierCode, name: $legData['carrier']);

        return new Flight(
            price: $price,
            currency: $currency,
            origin: $origin,
            destination: $destination,
            departure: $departure,
            arrival: $arrival,
            durationInMinutes: $this->parseDuration($durationText),
            stopCount: $this->parseStops($stopsText),
            flightNumber: null,
            marketingCarrier: $marketingCarrier,
            operatingCarrier: $operatingCarrier,
        );
    }

    private function legLabel(DOMXPath $xpath, DOMNode $leg): string
    {
        $node = $this->queryFirst($xpath, './/input[starts-with(@aria-label, "Leg ")]', $leg);

        if ($node === null) {
            throw $this->unparseable('A flight leg is missing its accessibility label.');
        }

        return trim($node->getAttribute('aria-label'));
    }

    /**
     * @return array{carrier: string, origin: string, destination: string, departure: string, arrival: string}
     */
    private function matchLegLabel(string $label): array
    {
        $pattern = '/^Leg \d+: (?<carrier>.+?), (?<origin>[A-Z]{3}) (?<departure>\d{1,2}:\d{2}\s?[ap]m) - (?<destination>[A-Z]{3}) (?<arrival>\d{1,2}:\d{2}\s?[ap]m)\./u';

        if (preg_match($pattern, $label, $matches) !== 1) {
            throw $this->unparseable('A flight leg label has an unexpected format.');
        }

        return [
            'carrier' => trim($matches['carrier']),
            'origin' => $matches['origin'],
            'destination' => $matches['destination'],
            'departure' => $matches['departure'],
            'arrival' => $matches['arrival'],
        ];
    }

    /**
     * @return array{origin: string, destination: string}
     */
    private function airportCities(DOMXPath $xpath, DOMNode $leg): array
    {
        $nodes = $xpath->query('.//div[contains(@class, "xdW8")]//div[@title]', $leg);

        if ($nodes === false || $nodes->length < 2) {
            throw $this->unparseable('A flight leg is missing its airport cities.');
        }

        $originNode = $nodes->item(0);
        $destinationNode = $nodes->item(1);

        if ($originNode === null || $destinationNode === null) {
            throw $this->unparseable('A flight leg is missing its airport cities.');
        }

        return [
            'origin' => trim($originNode->getAttribute('title')),
            'destination' => trim($destinationNode->getAttribute('title')),
        ];
    }

    private function carrierCode(DOMXPath $xpath, DOMNode $leg): string
    {
        $node = $this->queryFirst($xpath, './/img[contains(@src, "provider-logos/airlines")]', $leg);

        if ($node === null) {
            throw $this->unparseable('A flight leg is missing its carrier logo.');
        }

        $source = $node->getAttribute('src');

        if (preg_match('~/airlines/v/([A-Z0-9]{2,3})\.png~i', $source, $matches) !== 1) {
            throw $this->unparseable('A flight leg carrier logo has an unexpected format.');
        }

        return strtoupper($matches[1]);
    }

    private function arrivalDayOffset(DOMXPath $xpath, DOMNode $leg): int
    {
        $node = $this->queryFirst($xpath, './/div[contains(@class, "VY2U")]//sup', $leg);

        if ($node === null) {
            return 0;
        }

        if (preg_match('/\+(\d+)/', trim($node->textContent), $matches) === 1) {
            return (int) $matches[1];
        }

        return 0;
    }

    private function parseDateTime(string $date, string $time): CarbonImmutable
    {
        $normalizedTime = preg_replace('/(\d{1,2}:\d{2})([ap]m)/i', '$1 $2', trim($time));

        $dateTime = CarbonImmutable::createFromFormat(
            'Y-m-d g:i a',
            $date.' '.$normalizedTime,
            'UTC',
        );

        if ($dateTime === false) {
            throw $this->unparseable('A flight leg has an unparseable time.');
        }

        return $dateTime;
    }

    private function parseDuration(string $duration): int
    {
        $hours = 0;
        $minutes = 0;

        if (preg_match('/(\d+)\s*h/', $duration, $matches) === 1) {
            $hours = (int) $matches[1];
        }

        if (preg_match('/(\d+)\s*m/', $duration, $matches) === 1) {
            $minutes = (int) $matches[1];
        }

        if ($hours === 0 && $minutes === 0) {
            throw $this->unparseable('A flight leg has an unparseable duration.');
        }

        return ($hours * 60) + $minutes;
    }

    private function parseStops(string $stops): int
    {
        $normalized = strtolower(trim($stops));

        if (str_contains($normalized, 'nonstop')) {
            return 0;
        }

        if (preg_match('/(\d+)\+?\s*stop/', $normalized, $matches) === 1) {
            return (int) $matches[1];
        }

        throw $this->unparseable('A flight leg has an unparseable stop count.');
    }

    private function parsePrice(string $priceText, string $decimalSeparator, string $thousandsSeparator): int|float
    {
        $numeric = preg_replace('/[^0-9.,]/', '', $priceText);

        if ($numeric === null || $numeric === '') {
            throw $this->unparseable('A result card has an unparseable price.');
        }

        $numeric = str_replace($thousandsSeparator, '', $numeric);
        $numeric = str_replace($decimalSeparator, '.', $numeric);

        if (! is_numeric($numeric)) {
            throw $this->unparseable('A result card has an unparseable price.');
        }

        if (str_contains($numeric, '.')) {
            return (float) $numeric;
        }

        return (int) $numeric;
    }

    private function requiredText(DOMXPath $xpath, string $expression, DOMNode $context, string $field): string
    {
        $text = $this->firstNodeText($xpath, $expression, $context);

        if ($text === null) {
            throw $this->unparseable(sprintf('A flight leg is missing its %s.', $field));
        }

        return $text;
    }

    private function firstNodeText(DOMXPath $xpath, string $expression, DOMNode $context): ?string
    {
        $node = $this->queryFirst($xpath, $expression, $context);

        if ($node === null) {
            return null;
        }

        $text = trim($node->textContent);

        return $text === '' ? null : $text;
    }

    private function queryFirst(DOMXPath $xpath, string $expression, DOMNode $context): ?DOMNode
    {
        $nodes = $xpath->query($expression, $context);

        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        return $nodes->item(0);
    }

    private function unparseable(string $message): UnparseableFlightContentException
    {
        return new UnparseableFlightContentException(
            message: $message,
            reason: 'unparseable_content',
            provider: $this->providerName,
        );
    }
}
