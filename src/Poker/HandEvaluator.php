<?php
/**
 * Évaluateur de mains de Texas Hold'em.
 *
 * Une carte est une chaîne "valeur-couleur" : "10-H", "A-S", "7-D"…
 * rank() renvoie un score entier comparable (plus grand = meilleure main) :
 *   catégorie × 15^5 + départage encodé en base 15 (5 chiffres).
 * Le départage suit l'ordre officiel : d'abord les groupes (carré, brelan,
 * paires) du plus gros au plus petit, puis les kickers.
 */

class HandEvaluator
{
    public const HIGH_CARD      = 0;
    public const PAIR           = 1;
    public const TWO_PAIR       = 2;
    public const TRIPS          = 3;
    public const STRAIGHT       = 4;
    public const FLUSH          = 5;
    public const FULL_HOUSE     = 6;
    public const QUADS          = 7;
    public const STRAIGHT_FLUSH = 8;
    public const ROYAL_FLUSH    = 9;

    private const NAMES = [
        self::HIGH_CARD      => 'Carte haute',
        self::PAIR           => 'Paire',
        self::TWO_PAIR       => 'Deux paires',
        self::TRIPS          => 'Brelan',
        self::STRAIGHT       => 'Suite',
        self::FLUSH          => 'Couleur',
        self::FULL_HOUSE     => 'Full',
        self::QUADS          => 'Carré',
        self::STRAIGHT_FLUSH => 'Quinte flush',
        self::ROYAL_FLUSH    => 'Quinte flush royale',
    ];

    private const VALUE_NAMES = [
        2 => '2', 3 => '3', 4 => '4', 5 => '5', 6 => '6', 7 => '7', 8 => '8', 9 => '9',
        10 => '10', 11 => 'Valets', 12 => 'Dames', 13 => 'Rois', 14 => 'As',
    ];

    public static function newDeck(): array
    {
        $deck = [];
        foreach (['H', 'D', 'C', 'S'] as $suit) {
            foreach (['2', '3', '4', '5', '6', '7', '8', '9', '10', 'J', 'Q', 'K', 'A'] as $value) {
                $deck[] = "$value-$suit";
            }
        }
        // Mélange de Fisher-Yates avec un générateur cryptographique
        for ($i = count($deck) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$deck[$i], $deck[$j]] = [$deck[$j], $deck[$i]];
        }
        return $deck;
    }

    public static function cardValue(string $value): int
    {
        switch ($value) {
            case 'A': return 14;
            case 'K': return 13;
            case 'Q': return 12;
            case 'J': return 11;
            default:  return (int) $value;
        }
    }

    /** "10-H" → ['v' => 10, 's' => 'H'] */
    public static function parse(string $card): ?array
    {
        $parts = explode('-', $card);
        if (count($parts) !== 2) {
            return null;
        }
        return ['v' => self::cardValue($parts[0]), 's' => $parts[1]];
    }

    /**
     * Meilleure main possible avec ces cartes (2 à 7).
     * @return array{score:int, category:int, name:string}
     */
    public static function evaluate(array $cards): array
    {
        $parsed = [];
        foreach ($cards as $card) {
            if (is_string($card) && ($c = self::parse($card))) {
                $parsed[] = $c;
            }
        }
        if (!$parsed) {
            return ['score' => 0, 'category' => self::HIGH_CARD, 'name' => ''];
        }

        $best = null;
        if (count($parsed) <= 5) {
            $best = self::score($parsed);
        } else {
            foreach (self::combinations($parsed, 5) as $combo) {
                $result = self::score($combo);
                if ($best === null || $result['score'] > $best['score']) {
                    $best = $result;
                }
            }
        }
        return $best;
    }

    public static function rank(array $cards): int
    {
        return self::evaluate($cards)['score'];
    }

    /** Évalue 5 cartes (ou moins : pas de suite ni couleur possible dans ce cas) */
    private static function score(array $cards): array
    {
        $values = array_column($cards, 'v');
        rsort($values);
        $count = count($cards);

        $isFlush = $count === 5 && count(array_unique(array_column($cards, 's'))) === 1;
        $straightHigh = $count === 5 ? self::straightHigh($values) : 0;

        // Groupes triés par taille puis par valeur : [valeur => nombre]
        $groups = array_count_values($values);
        uksort($groups, function ($a, $b) use ($groups) {
            return [$groups[$b], $b] <=> [$groups[$a], $a];
        });
        $ordered = array_keys($groups);   // valeurs dans l'ordre de départage
        $sizes = array_values($groups);   // tailles des groupes

        if ($isFlush && $straightHigh) {
            $category = $straightHigh === 14 ? self::ROYAL_FLUSH : self::STRAIGHT_FLUSH;
            $tiebreak = [$straightHigh];
        } elseif ($sizes[0] === 4) {
            $category = self::QUADS;
            $tiebreak = $ordered;
        } elseif ($sizes[0] === 3 && ($sizes[1] ?? 0) >= 2) {
            $category = self::FULL_HOUSE;
            $tiebreak = $ordered;
        } elseif ($isFlush) {
            $category = self::FLUSH;
            $tiebreak = $values;
        } elseif ($straightHigh) {
            $category = self::STRAIGHT;
            $tiebreak = [$straightHigh];
        } elseif ($sizes[0] === 3) {
            $category = self::TRIPS;
            $tiebreak = $ordered;
        } elseif ($sizes[0] === 2 && ($sizes[1] ?? 0) === 2) {
            $category = self::TWO_PAIR;
            $tiebreak = $ordered;
        } elseif ($sizes[0] === 2) {
            $category = self::PAIR;
            $tiebreak = $ordered;
        } else {
            $category = self::HIGH_CARD;
            $tiebreak = $values;
        }

        $score = $category;
        for ($i = 0; $i < 5; $i++) {
            $score = $score * 15 + ($tiebreak[$i] ?? 0);
        }

        return ['score' => $score, 'category' => $category, 'name' => self::describe($category, $ordered, $straightHigh)];
    }

    /** Hauteur de la suite (5 pour la "roue" A-2-3-4-5), 0 si pas de suite */
    private static function straightHigh(array $valuesDesc): int
    {
        $unique = array_values(array_unique($valuesDesc));
        if (count($unique) !== 5) {
            return 0;
        }
        if ($unique[0] - $unique[4] === 4) {
            return $unique[0];
        }
        if ($unique === [14, 5, 4, 3, 2]) {
            return 5;
        }
        return 0;
    }

    private const VALUE_SINGULAR = [
        2 => '2', 3 => '3', 4 => '4', 5 => '5', 6 => '6', 7 => '7', 8 => '8', 9 => '9',
        10 => '10', 11 => 'Valet', 12 => 'Dame', 13 => 'Roi', 14 => 'As',
    ];

    private static function describe(int $category, array $ordered, int $straightHigh): string
    {
        $plural = self::VALUE_NAMES;
        $one = self::VALUE_SINGULAR;
        $name = self::NAMES[$category];
        $of = function (int $v) use ($plural) {
            return ($v === 14 ? "d'" : 'de ') . $plural[$v];
        };

        switch ($category) {
            case self::PAIR:
            case self::TRIPS:
            case self::QUADS:
                return "$name " . $of($ordered[0]);
            case self::TWO_PAIR:
                return "$name, " . $plural[$ordered[0]] . ' et ' . $plural[$ordered[1]];
            case self::FULL_HOUSE:
                return "$name, " . $plural[$ordered[0]] . ' par les ' . $plural[$ordered[1]];
            case self::STRAIGHT:
            case self::STRAIGHT_FLUSH:
                return "$name hauteur " . $one[$straightHigh];
            case self::FLUSH:
                return "$name hauteur " . $one[$ordered[0]];
            case self::HIGH_CARD:
                return "$name : " . $one[$ordered[0]];
            default:
                return $name;
        }
    }

    /** Toutes les combinaisons de $k éléments parmi $items */
    private static function combinations(array $items, int $k): array
    {
        if ($k === 0) {
            return [[]];
        }
        if (count($items) < $k) {
            return [];
        }
        $first = array_shift($items);
        $with = [];
        foreach (self::combinations($items, $k - 1) as $combo) {
            array_unshift($combo, $first);
            $with[] = $combo;
        }
        return array_merge($with, self::combinations($items, $k));
    }
}
