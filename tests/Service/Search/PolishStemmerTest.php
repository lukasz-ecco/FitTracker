<?php

namespace App\Tests\Service\Search;

use App\Service\Search\PolishStemmer;
use PHPUnit\Framework\TestCase;

class PolishStemmerTest extends TestCase
{
    private PolishStemmer $stemmer;

    protected function setUp(): void
    {
        $this->stemmer = new PolishStemmer();
    }

    public function testRemovePolishDiacritics(): void
    {
        $this->assertSame('zazolc gesla jazn', PolishStemmer::removePolishDiacritics('zażółć gęślą jaźń'));
        $this->assertSame('ZAZOLC GESLA JAZN', PolishStemmer::removePolishDiacritics('ZAŻÓŁĆ GĘŚLĄ JAŹŃ'));
    }

    public function testStemPhraseFiltersStopWordsAndTrimsWithOrWithoutDiacritics(): void
    {
        $phraseWithDiacritics = "  wyciskanie na ławce ze sztangą w opadzie  ";
        $phraseWithoutDiacritics = "  wyciskanie na lawce ze sztanga w opadzie  ";

        $tokenGroups1 = $this->stemmer->stemPhrase($phraseWithDiacritics);
        $tokenGroups2 = $this->stemmer->stemPhrase($phraseWithoutDiacritics);

        // Fraza z polskimi znakami i bez nich produkuje identyczne grupy wariantów
        $this->assertSame($tokenGroups1, $tokenGroups2);

        $flattened = array_merge(...$tokenGroups1);

        // 'na', 'ze', 'w' powinny być odfiltrowane
        $this->assertNotContains('na', $flattened);
        $this->assertNotContains('ze', $flattened);
        $this->assertNotContains('w', $flattened);

        // Znormalizowane do ASCII rdzenie i oboczności
        $this->assertContains('wycisk', $flattened);
        $this->assertContains('lawk', $flattened);
        $this->assertContains('lawc', $flattened);
        $this->assertContains('sztang', $flattened);
        $this->assertContains('opad', $flattened);
    }

    public function testStemLocativeAlternation(): void
    {
        // Alternation -ce -> -k / -c (ASCII)
        $this->assertSame('lawk', $this->stemmer->stemWord('ławce'));
        $this->assertSame('lawk', $this->stemmer->stemWord('lawce'));
        $this->assertSame('klatk', $this->stemmer->stemWord('klatce'));
        $this->assertSame('link', $this->stemmer->stemWord('lince'));

        // Alternation -dze -> -g (ASCII)
        $this->assertSame('sztang', $this->stemmer->stemWord('sztandze'));
        $this->assertSame('nog', $this->stemmer->stemWord('nodze'));

        // Alternation -dzie -> -d (ASCII)
        $this->assertSame('opad', $this->stemmer->stemWord('opadzie'));
        $this->assertSame('przysiad', $this->stemmer->stemWord('przysiadzie'));
    }

    public function testStemCommonFitnessEndings(): void
    {
        // Inflections of hantle
        $this->assertSame('hantl', $this->stemmer->stemWord('hantlami'));
        $this->assertSame('hantl', $this->stemmer->stemWord('hantle'));
        $this->assertSame('hantl', $this->stemmer->stemWord('hantli'));
        $this->assertSame('hantl', $this->stemmer->stemWord('hantlem'));

        // Inflections of sztanga
        $this->assertSame('sztang', $this->stemmer->stemWord('sztanga'));
        $this->assertSame('sztang', $this->stemmer->stemWord('sztangi'));
        $this->assertSame('sztang', $this->stemmer->stemWord('sztangą'));

        // Inflections of wyciskanie
        $this->assertSame('wycisk', $this->stemmer->stemWord('wyciskanie'));
        $this->assertSame('wycisk', $this->stemmer->stemWord('wyciskaniu'));
        $this->assertSame('wycisk', $this->stemmer->stemWord('wyciskaniem'));

        // Inflections of przysiady
        $this->assertSame('przysiad', $this->stemmer->stemWord('przysiad'));
        $this->assertSame('przysiad', $this->stemmer->stemWord('przysiady'));
        $this->assertSame('przysiad', $this->stemmer->stemWord('przysiadów'));
        $this->assertSame('przysiad', $this->stemmer->stemWord('przysiadami'));

        // Adjectives: skośnej, poziomej, prostej (normalized ASCII)
        $this->assertSame('skosn', $this->stemmer->stemWord('skośnej'));
        $this->assertSame('skosn', $this->stemmer->stemWord('skosnej'));
        $this->assertSame('poziom', $this->stemmer->stemWord('poziomej'));
        $this->assertSame('prost', $this->stemmer->stemWord('prostej'));

        // E ruchome: drążek / drazek -> drazk
        $this->assertSame('drazk', $this->stemmer->stemWord('drążek'));
        $this->assertSame('drazk', $this->stemmer->stemWord('drazek'));
    }

    public function testStemShortWordsPreserved(): void
    {
        $this->assertSame('bok', $this->stemmer->stemWord('bok'));
        $this->assertSame('pas', $this->stemmer->stemWord('pas'));
        $this->assertSame('hak', $this->stemmer->stemWord('hak'));
    }

    public function testEmptyOrPunctuationOnlyReturnsEmpty(): void
    {
        $this->assertSame([], $this->stemmer->stemPhrase(''));
        $this->assertSame([], $this->stemmer->stemPhrase('   '));
        $this->assertSame([], $this->stemmer->stemPhrase('..., !? -'));
    }
}
