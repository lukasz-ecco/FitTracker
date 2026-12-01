<?php

namespace App\Service\Search;

class PolishStemmer
{
    private const STOP_WORDS = [
        'w', 'z', 'o', 'u', 'i', 'a',
        'na', 'do', 'po', 'od', 'za', 'ze', 'we', 'ku', 'dla', 'pod', 'nad', 'przy', 'oraz', 'lub'
    ];

    /**
     * Usuwa polskie znaki diakrytyczne (ogony, kreski, kropki).
     */
    public static function removePolishDiacritics(string $text): string
    {
        return strtr($text, [
            'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
            'Ą' => 'A', 'Ć' => 'C', 'Ę' => 'E', 'Ł' => 'L', 'Ń' => 'N', 'Ó' => 'O', 'Ś' => 'S', 'Ź' => 'Z', 'Ż' => 'Z',
        ]);
    }

    /**
     * Dzieli frazę na słowa kluczowe, oczyszcza ze znaków interpunkcyjnych,
     * normalizuje polskie znaki diakrytyczne do formy ASCII, filtruje słowa łączące (stop-words)
     * oraz sprowadza każde słowo do grupy wariantów rdzenia.
     *
     * @return array<int, string[]> Tablica grup wariantów rdzenia (każda grupa to alternatywy dla 1 słowa)
     */
    public function stemPhrase(string $phrase): array
    {
        $normalized = self::removePolishDiacritics(mb_strtolower(trim($phrase)));
        $words = preg_split('/\s+/', $normalized, -1, PREG_SPLIT_NO_EMPTY);
        if (!$words) {
            return [];
        }

        $tokenGroups = [];
        foreach ($words as $word) {
            $cleaned = trim($word, " \t\n\r\0\x0B.,;:!?-()[]\"'/\\`~@#$%^&*_+={}|<>");
            if ($cleaned === '' || in_array($cleaned, self::STOP_WORDS, true)) {
                continue;
            }

            $variants = $this->stemWordVariants($cleaned);
            if (!empty($variants)) {
                $tokenGroups[] = $variants;
            }
        }

        return $tokenGroups;
    }

    /**
     * Sprowadza pojedyncze słowo do głównego wariantu rdzenia (z usunięciem znaków diakrytycznych).
     */
    public function stemWord(string $word): string
    {
        $normalized = self::removePolishDiacritics(mb_strtolower(trim($word)));
        $variants = $this->stemWordVariants($normalized);
        return $variants[0] ?? $normalized;
    }

    /**
     * Zwraca listę wariantów rdzenia dla danego słowa (w formie ASCII),
     * uwzględniając oboczności fleksyjne w języku polskim.
     *
     * @return string[]
     */
    public function stemWordVariants(string $word): array
    {
        $word = self::removePolishDiacritics(mb_strtolower(trim($word)));
        $len = mb_strlen($word);
        if ($len <= 3) {
            return [$word];
        }

        // 1. Oboczności miejscownika (locative alternations):
        // Np. opadzie -> opad / opadz
        if (str_ends_with($word, 'dzie') && $len > 5) {
            $base = mb_substr($word, 0, -4);
            return [$base . 'd', $base . 'dz'];
        }
        // Np. chwycie -> chwyt / chwyc
        if (str_ends_with($word, 'cie') && $len > 4) {
            $base = mb_substr($word, 0, -3);
            return [$base . 't', $base . 'c'];
        }
        // Np. lawce (ławce) -> lawk / lawc, klatce -> klatk / klatc
        if (str_ends_with($word, 'ce') && $len > 4) {
            $base = mb_substr($word, 0, -2);
            return [$base . 'k', $base . 'c'];
        }
        // Np. sztandze -> sztang / sztandz
        if (str_ends_with($word, 'dze') && $len > 4) {
            $base = mb_substr($word, 0, -3);
            return [$base . 'g', $base . 'dz'];
        }

        // 2. Rzeczowniki odczasownikowe (gerundium): wyciskanie / wyciskaniu / wyciskaniem
        if ((str_ends_with($word, 'aniu') || str_ends_with($word, 'eniu')) && $len > 5) {
            return [mb_substr($word, 0, -4)];
        }
        if ((str_ends_with($word, 'aniem') || str_ends_with($word, 'eniem')) && $len > 6) {
            return [mb_substr($word, 0, -5)];
        }
        if ((str_ends_with($word, 'ania') || str_ends_with($word, 'enia')) && $len > 5) {
            return [mb_substr($word, 0, -4)];
        }
        if ((str_ends_with($word, 'anie') || str_ends_with($word, 'enie')) && $len > 5) {
            return [mb_substr($word, 0, -4)];
        }

        // 3. E ruchome (np. drazek -> drazk)
        if (str_ends_with($word, 'ek') && $len > 4) {
            $base = mb_substr($word, 0, -2) . 'k';
            $prefix = mb_substr($word, 0, -2);
            return [$base, $prefix . 'c'];
        }

        // 4. Końcówki fleksyjne rzeczowników i przymiotników (w postaci znormalizowanej ASCII)
        $endings = [
            'owego', 'owych', 'iach', 'iami', 'iow', 'owym', 'owej',
            'ach', 'ami', 'ego', 'emu', 'ych', 'ich', 'owi', 'iem', 'om',
            'ej', 'ym', 'im', 'ie', 'ze', 'em', 'ow', 'am', 'iu',
            'y', 'e', 'a', 'i', 'u', 'o'
        ];

        foreach ($endings as $ending) {
            $endingLen = mb_strlen($ending);
            if ($len - $endingLen >= 3 && str_ends_with($word, $ending)) {
                $base = mb_substr($word, 0, $len - $endingLen);

                // Obsługa formy mianownika z obocznością, np. lawk-a -> lawk oraz lawc
                if (str_ends_with($base, 'k') && mb_strlen($base) >= 3) {
                    $prefix = mb_substr($base, 0, -1);
                    return [$base, $prefix . 'c'];
                }
                // Np. sztang-a -> sztang oraz sztandz
                if (str_ends_with($base, 'g') && mb_strlen($base) >= 3) {
                    $prefix = mb_substr($base, 0, -1);
                    return [$base, $prefix . 'dz'];
                }
                // Np. opad- -> opad oraz opadz
                if (str_ends_with($base, 'd') && mb_strlen($base) >= 3) {
                    return [$base, $base . 'z'];
                }

                return [$base];
            }
        }

        return [$word];
    }
}
