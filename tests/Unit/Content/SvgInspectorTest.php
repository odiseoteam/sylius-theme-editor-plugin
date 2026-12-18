<?php

declare(strict_types=1);

namespace Tests\Odiseo\SyliusThemeEditorPlugin\Unit\Content;

use Odiseo\SyliusThemeEditorPlugin\Content\SvgInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SvgInspectorTest extends TestCase
{
    private const NS = 'xmlns="http://www.w3.org/2000/svg"';

    /** @return iterable<string, array{string}> */
    public static function drawings(): iterable
    {
        yield 'paths' => ['<svg ' . self::NS . ' viewBox="0 0 10 10"><path d="M0 0h10v10z" fill="#123456"/></svg>'];
        yield 'prolog' => ['<?xml version="1.0" encoding="UTF-8"?><svg ' . self::NS . '><rect width="4" height="4"/></svg>'];
        yield 'standard doctype' => ['<?xml version="1.0"?><!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg ' . self::NS . '><circle r="2"/></svg>'];
        yield 'style with fills' => ['<svg ' . self::NS . '><defs><style>.a{fill:#123456}.b{stroke:url(#g)}</style></defs><path class="a" d="M0 0"/></svg>'];
        yield 'gradient' => ['<svg ' . self::NS . '><linearGradient id="a"><stop offset="0" stop-color="#fff"/></linearGradient><rect fill="url(#a)" width="1" height="1"/></svg>'];
        yield 'local use' => ['<svg ' . self::NS . ' xmlns:xlink="http://www.w3.org/1999/xlink"><symbol id="a"><path d="M0 0"/></symbol><use href="#a"/><use xlink:href="#a"/></svg>'];
        yield 'text' => ['<svg ' . self::NS . '><title>Logo</title><desc>Mark</desc><text x="0" y="10">Shop<tspan>!</tspan></text></svg>'];
        yield 'inkscape' => ['<svg ' . self::NS . ' xmlns:inkscape="http://www.inkscape.org/namespaces/inkscape" xmlns:sodipodi="http://sodipodi.sourceforge.net/DTD/sodipodi-0.dtd" xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#" xmlns:cc="http://creativecommons.org/ns#" xmlns:dc="http://purl.org/dc/elements/1.1/" inkscape:version="1.3" sodipodi:docname="logo.svg"><sodipodi:namedview id="v" inkscape:zoom="2"/><metadata><rdf:RDF><cc:Work><dc:title>Logo</dc:title></cc:Work></rdf:RDF></metadata><g inkscape:label="Layer 1"><path d="M0 0"/></g></svg>'];
        yield 'drop shadow' => ['<svg ' . self::NS . '><defs><filter id="s" x="0" y="0" width="2" height="2" filterUnits="userSpaceOnUse" color-interpolation-filters="sRGB"><feFlood flood-opacity="0" result="b"/><feColorMatrix in="SourceAlpha" type="matrix" values="0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 127 0"/><feOffset dy="4"/><feGaussianBlur stdDeviation="2"/><feComposite in2="b" operator="out"/><feBlend in="SourceGraphic" mode="normal"/><feMerge><feMergeNode in="b"/></feMerge></filter></defs><rect width="1" height="1" filter="url(#s)"/></svg>'];
        yield 'pattern and marker' => ['<svg ' . self::NS . '><defs><pattern id="p" width="4" height="4" patternUnits="userSpaceOnUse"><path d="M0 0h2v2z"/></pattern><marker id="m" markerWidth="4" markerHeight="4"><circle r="1"/></marker></defs><rect fill="url(#p)" width="8" height="8"/><line x2="4" marker-end="url(#m)"/></svg>'];
        yield 'clip and mask' => ['<svg ' . self::NS . '><clipPath id="c"><rect width="1" height="1"/></clipPath><mask id="m"><ellipse rx="1" ry="1"/></mask><g clip-path="url(#c)" mask="url(#m)"><polygon points="0,0 1,1"/><polyline points="0,0 1,1"/><line x2="1"/></g></svg>'];
    }

    /** @return iterable<string, array{string}> */
    public static function withCode(): iterable
    {
        yield 'script' => ['<svg ' . self::NS . '><script>alert(1)</script></svg>'];
        yield 'script in capitals' => ['<svg ' . self::NS . '><SCRIPT>alert(1)</SCRIPT></svg>'];
        yield 'onload on the root' => ['<svg ' . self::NS . ' onload="alert(1)"><path d="M0 0"/></svg>'];
        yield 'onclick on a path' => ['<svg ' . self::NS . '><path d="M0 0" onClick="alert(1)"/></svg>'];
        yield 'foreignObject' => ['<svg ' . self::NS . '><foreignObject><div xmlns="http://www.w3.org/1999/xhtml">x</div></foreignObject></svg>'];
        yield 'javascript link' => ['<svg ' . self::NS . ' xmlns:xlink="http://www.w3.org/1999/xlink"><a xlink:href="javascript:alert(1)"><path d="M0 0"/></a></svg>'];
        yield 'external use' => ['<svg ' . self::NS . '><use href="https://evil.test/a.svg#x"/></svg>'];
        yield 'external use with xlink' => ['<svg ' . self::NS . ' xmlns:xlink="http://www.w3.org/1999/xlink"><use xlink:href="https://evil.test/a.svg#x"/></svg>'];
        yield 'image' => ['<svg ' . self::NS . '><image href="data:image/png;base64,AAAA"/></svg>'];
        yield 'style import' => ['<svg ' . self::NS . '><style>@import url(https://evil.test/a.css);</style></svg>'];
        yield 'style with external url' => ['<svg ' . self::NS . '><style>.a{fill:url(https://evil.test/x)}</style></svg>'];
        yield 'style with escapes' => ['<svg ' . self::NS . '><style>.a{fill:u\\72l(https://evil.test/x)}</style></svg>'];
        yield 'image-set' => ['<svg ' . self::NS . '><style>.a{background-image:image-set("https://evil.test/x.png" 1x)}</style></svg>'];
        yield 'webkit image-set in an attribute' => ['<svg ' . self::NS . '><rect style="background:-webkit-image-set(\'https://evil.test/x.png\' 1x)"/></svg>'];
        yield 'filter image' => ['<svg ' . self::NS . '><filter id="f"><feImage href="#a"/></filter></svg>'];
        yield 'style attribute with url' => ['<svg ' . self::NS . '><rect style="background:url(https://evil.test/x)"/></svg>'];
        yield 'expression' => ['<svg ' . self::NS . '><rect style="width:expression(alert(1))"/></svg>'];
        yield 'animate on href' => ['<svg ' . self::NS . '><a><animate attributeName="href" to="javascript:alert(1)"/></a></svg>'];
        yield 'set' => ['<svg ' . self::NS . '><set attributeName="onmouseover" to="alert(1)"/></svg>'];
        yield 'entity' => ['<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x "y">]><svg ' . self::NS . '><text>&x;</text></svg>'];
        yield 'external entity' => ['<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg ' . self::NS . '><text>&x;</text></svg>'];
        yield 'stylesheet instruction' => ['<?xml version="1.0"?><?xml-stylesheet href="https://evil.test/a.css"?><svg ' . self::NS . '/>'];
        yield 'xhtml script' => ['<svg ' . self::NS . '><h:script xmlns:h="http://www.w3.org/1999/xhtml">alert(1)</h:script></svg>'];
        yield 'html' => ['<html><body><svg ' . self::NS . '/></body></html>'];
        yield 'not xml' => ['just some text'];
        yield 'empty' => [''];
        yield 'svg without namespace' => ['<svg><path d="M0 0"/></svg>'];
        yield 'other root' => ['<g ' . self::NS . '><path d="M0 0"/></g>'];
    }

    #[DataProvider('drawings')]
    public function testADrawingIsAccepted(string $svg): void
    {
        self::assertTrue((new SvgInspector())->isDrawing($svg));
    }

    #[DataProvider('withCode')]
    public function testAnythingThatCanRunOrLoadIsRejected(string $svg): void
    {
        self::assertFalse((new SvgInspector())->isDrawing($svg));
    }
}
