<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Tests\Architecture;

use PDF\HtmlToPdf\Exception\ConversionException;
use PDF\HtmlToPdf\Exception\LimitExceeded;
use PDF\HtmlToPdf\Exception\UnsupportedFeature;
use PDF\HtmlToPdf\Parsing\BoundedTreeBuilder;
use PHPUnit\Framework\TestCase;

/** Business objects collaborate through composition, without concrete inheritance. */
final class CompositionTest extends TestCase
{
    public function testProductionInheritanceIsRestrictedToExplicitIntegrationContracts(): void
    {
        $root = dirname(__DIR__, 2) . '/src';
        $actual = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $class = 'PDF\\HtmlToPdf\\' . str_replace('/', '\\', substr($file->getPathname(), strlen($root) + 1, -4));
            $reflection = new \ReflectionClass($class);
            self::assertFalse($reflection->isTrait(), $class . ' must use composed collaborators, not traits.');
            if (($parent = $reflection->getParentClass()) !== false) {
                $actual[$class] = $parent->getName();
            }
        }
        $expected = [
            BoundedTreeBuilder::class => \Masterminds\HTML5\Parser\DOMTreeBuilder::class,
            ConversionException::class => \RuntimeException::class,
            LimitExceeded::class => ConversionException::class,
            UnsupportedFeature::class => ConversionException::class,
        ];
        ksort($expected);
        ksort($actual);
        self::assertSame($expected, $actual, 'New production inheritance requires an explicit architectural decision.');
    }
}
