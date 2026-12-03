<?php
namespace CustomGeoBlock\Tests\Unit;

use CustomGeoBlock\Detection\AcceptLanguage;
use CustomGeoBlock\Detection\LanguageTag;
use PHPUnit\Framework\TestCase;

class LanguageTest extends TestCase {

	private function tags( $h ) {
		return array_map( function ( $t ) { return $t->tag; }, AcceptLanguage::parse( $h ) );
	}

	public function test_parse_orders_by_weight_and_drops_q0_and_invalid() {
		$this->assertSame( array( 'zh-CN', 'zh', 'en-US', 'en' ), $this->tags( 'en;q=0.4, zh-CN, en-US;q=0.6, zh;q=0.9, fr;q=0, !!bad, de;q=2' ) );
		$this->assertSame( array(), $this->tags( '' ) );
		$this->assertSame( array( 'es-EC', 'es' ), $this->tags( 'es-ec,es;q=0.9' ) );
	}

	public function test_ties_keep_header_order() {
		$this->assertSame( array( 'pt-BR', 'pt-PT', 'pt' ), $this->tags( 'pt-BR;q=0.8, pt-PT;q=0.8, pt;q=0.5' ) );
	}

	public function test_canonical_case_and_script_parsing() {
		$t = LanguageTag::parse( 'ZH-hant-tw' );
		$this->assertSame( 'zh-Hant-TW', $t->tag );
		$this->assertSame( 'Hant', $t->script );
		$this->assertSame( 'TW', $t->region );
		$this->assertSame( 'es-419', LanguageTag::parse( 'es-419' )->tag );
		$this->assertSame( 'zh-CN', LanguageTag::parse( 'zh_CN' )->tag );
	}

	public function test_simplified_vs_traditional_chinese() {
		foreach ( array( 'zh-CN', 'zh-SG', 'zh-Hans', 'zh-Hans-HK' ) as $tag ) {
			$this->assertTrue( LanguageTag::parse( $tag )->matches( 'zh-Hans' ), $tag . ' is Simplified' );
			$this->assertFalse( LanguageTag::parse( $tag )->matches( 'zh-Hant' ), $tag . ' is not Traditional' );
		}
		foreach ( array( 'zh-TW', 'zh-HK', 'zh-MO', 'zh-Hant', 'zh-Hant-CN' ) as $tag ) {
			$this->assertTrue( LanguageTag::parse( $tag )->matches( 'zh-Hant' ), $tag . ' is Traditional' );
			$this->assertFalse( LanguageTag::parse( $tag )->matches( 'zh-Hans' ), $tag . ' is not Simplified' );
		}
		$this->assertFalse( LanguageTag::parse( 'zh' )->matches( 'zh-Hans' ), 'bare zh has no implied script' );
		$this->assertTrue( LanguageTag::parse( 'zh' )->matches( 'zh' ) );
		$this->assertTrue( LanguageTag::parse( 'zh-Hant-TW' )->matches( 'zh-TW' ) );
		$this->assertTrue( LanguageTag::parse( 'zh-TW' )->matches( 'zh' ) );
	}

	public function test_exact_and_prefix_modes() {
		$this->assertTrue( LanguageTag::parse( 'en-GB' )->matches( 'en' ) );
		$this->assertFalse( LanguageTag::parse( 'en-GB' )->matches( 'en', 'exact' ) );
		$this->assertTrue( LanguageTag::parse( 'en-gb' )->matches( 'en-GB', 'exact' ) );
		$this->assertFalse( LanguageTag::parse( 'en' )->matches( 'en-GB' ) );
		$this->assertTrue( LanguageTag::parse( 'he' )->matches( '*' ) );
	}

	public function test_scope_and_threshold() {
		$tags = AcceptLanguage::parse( 'en-US, zh-CN;q=0.3' );
		$this->assertTrue( AcceptLanguage::matches( $tags, array( 'zh-Hans' ) ) );
		$this->assertFalse( AcceptLanguage::matches( $tags, array( 'zh-Hans' ), 'primary' ) );
		$this->assertFalse( AcceptLanguage::matches( $tags, array( 'zh-Hans' ), 'any', 0.5 ) );
		$this->assertTrue( AcceptLanguage::matches( $tags, array( 'zh-Hans' ), 'any', 0.3 ) );
		$this->assertFalse( AcceptLanguage::matches( AcceptLanguage::parse( '*' ), array( 'en' ) ), 'wildcard is not a language' );
	}

	public function test_header_limits() {
		$long = implode( ',', array_fill( 0, 200, 'en' ) );
		$this->assertLessThanOrEqual( AcceptLanguage::MAX_TAGS, count( AcceptLanguage::parse( $long ) ) );
	}
}
