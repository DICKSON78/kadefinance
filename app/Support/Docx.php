<?php

namespace App\Support;

/**
 * Word files (.docx) of the papers that are written here: made from the words on the page, and read back into them.
 * It knows what the editor knows: styles, fonts, colours, lists, tables with joined cells, pictures, links, page breaks, size and margins.
 */
class Docx
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const A = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const PARTS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /** A file that unfolds to more than this is refused; a small file can hide a very large one. */
    private const MOST_BYTES = 60_000_000;

    private const BLOCKS = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'table', 'blockquote', 'pre', 'hr'];

    private const STYLE_OF = ['h1' => 'Heading1', 'h2' => 'Heading2', 'h3' => 'Heading3', 'h4' => 'Heading4', 'blockquote' => 'Quote', 'w-title' => 'Title', 'w-subtitle' => 'Subtitle', 'w-quote' => 'Quote'];

    /** @var array<string, string> Path in the file => contents. */
    private array $media = [];

    /** @var list<array{0: string, 1: string, 2: bool}> Kind, target, and whether it is outside the file. */
    private array $links = [];

    /** @var list<array{0: string, 1: int}> Kind of each list, and where it begins. */
    private array $lists = [];

    /** @var array<string, mixed> */
    private array $look = [];

    /** @var ?callable(string): ?string */
    private $picture = null;

    /**
     * @param  array<string, mixed>  $look  Settings of the paper, its title and author, and the lines of the letterhead.
     * @param  callable(string): ?string  $picture  Gives the contents of a picture from its address.
     */
    public static function write(string $html, array $look, callable $picture): string
    {
        $one = new self;
        [$one->look, $one->picture] = [$look, $picture];

        return $one->pack($html);
    }

    /**
     * @param  callable(string): ?string  $keep  Keeps a picture and gives its new address.
     * @return array{html: string, settings: array<string, mixed>, title: ?string}
     *
     * @throws \DomainException
     */
    public static function read(string $path, callable $keep): array
    {
        $one = new self;
        $one->picture = $keep;

        return $one->unpack($path);
    }

    // ---- Writing -------------------------------------------------------------------------------------------------

    private function pack(string $html): string
    {
        $page = new \DOMDocument;
        $before = libxml_use_internal_errors(true);
        $page->loadHTML('<?xml encoding="utf-8"?><html><body>'.($html === '' ? '<p></p>' : $html).'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $body = $this->blocks($page->getElementsByTagName('body')->item(0), []);
        $look = $this->look;
        [$wide, $high] = ['A4' => [210, 297], 'A5' => [148, 210], 'Letter' => [215.9, 279.4], 'Legal' => [215.9, 355.6]][$look['size'] ?? 'A4'] ?? [210, 297];
        $lies = ($look['orientation'] ?? 'portrait') === 'landscape';
        [$wide, $high] = $lies ? [$high, $wide] : [$wide, $high];
        $mm = fn (int|float $value): int => (int) round($value * 56.6929);
        $name = $this->text((string) ($look['font'] ?? 'Arial'));
        $size = (int) round(($look['points'] ?? 11) * 2);
        $line = (int) round(($look['spacing'] ?? 1.15) * 240);

        $heads = implode('', array_map(fn (string $words, int $at): string => '<w:p><w:pPr><w:spacing w:after="0" w:line="240" w:lineRule="auto"/><w:jc w:val="center"/></w:pPr><w:r><w:rPr>'.($at === 0 ? '<w:b/><w:sz w:val="28"/>' : '<w:sz w:val="17"/>').'</w:rPr><w:t xml:space="preserve">'.$this->text($words).'</w:t></w:r></w:p>', $look['head'] ?? [], array_keys($look['head'] ?? [])));
        $heads .= $heads === '' ? '' : '<w:p><w:pPr><w:pBdr><w:bottom w:val="single" w:sz="6" w:space="1" w:color="999999"/></w:pBdr><w:spacing w:after="160"/></w:pPr></w:p>';
        $running = fn (string $words): string => '<w:p><w:pPr><w:spacing w:after="0"/></w:pPr><w:r><w:rPr><w:sz w:val="16"/><w:color w:val="555555"/></w:rPr><w:t xml:space="preserve">'.$this->text($words).'</w:t></w:r></w:p>';
        $field = fn (string $what): string => '<w:r><w:rPr><w:sz w:val="16"/></w:rPr><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:rPr><w:sz w:val="16"/></w:rPr><w:instrText xml:space="preserve"> '.$what.' </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:rPr><w:sz w:val="16"/></w:rPr><w:t>1</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r>';
        $said = fn (string $words): string => '<w:r><w:rPr><w:sz w:val="16"/></w:rPr><w:t xml:space="preserve">'.$words.'</w:t></w:r>';
        $sw = ($look['language'] ?? '') === 'sw';
        $numbers = match ($look['numbers'] ?? '') {
            'of' => '<w:p><w:pPr><w:jc w:val="center"/></w:pPr>'.$said($sw ? 'Ukurasa ' : 'Page ').$field('PAGE').$said($sw ? ' kati ya ' : ' of ').$field('NUMPAGES').'</w:p>', 'plain' => '<w:p><w:pPr><w:jc w:val="center"/></w:pPr>'.$field('PAGE').'</w:p>', default => '',
        };
        $files = [];
        $refs = '';
        if (filled($look['header'] ?? '')) {
            $files['word/header1.xml'] = $this->part('hdr', $running((string) $look['header']));
            $refs .= '<w:headerReference w:type="default" r:id="'.$this->link('header', 'header1.xml').'"/>';
        }
        if (filled($look['footer'] ?? '') || $numbers !== '') {
            $files['word/footer1.xml'] = $this->part('ftr', (filled($look['footer'] ?? '') ? $running((string) $look['footer']) : '').$numbers);
            $refs .= '<w:footerReference w:type="default" r:id="'.$this->link('footer', 'footer1.xml').'"/>';
        }
        $section = '<w:sectPr>'.$refs.'<w:pgSz w:w="'.$mm($wide).'" w:h="'.$mm($high).'"'.($lies ? ' w:orient="landscape"' : '').'/><w:pgMar w:top="'.$mm($look['top'] ?? 20).'" w:right="'.$mm($look['right'] ?? 20).'" w:bottom="'.$mm($look['bottom'] ?? 20).'" w:left="'.$mm($look['left'] ?? 25).'" w:header="567" w:footer="454" w:gutter="0"/></w:sectPr>';
        $this->link('styles', 'styles.xml');
        $this->link('numbering', 'numbering.xml');
        $files['word/document.xml'] = $this->part('document', '<w:body>'.$heads.$body.$section.'</w:body>');
        $files['word/styles.xml'] = $this->part('styles', $this->styles($name, $size, $line));
        $files['word/numbering.xml'] = $this->part('numbering', $this->numbering());
        $files['word/_rels/document.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="'.self::PARTS.'">'.implode('', array_map(fn (array $one, int $at): string => '<Relationship Id="rId'.($at + 1).'" Type="'.self::R.'/'.$one[0].'" Target="'.$this->text($one[1]).'"'.($one[2] ? ' TargetMode="External"' : '').'/>', $this->links, array_keys($this->links))).'</Relationships>';
        $files['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="'.self::PARTS.'"><Relationship Id="rId1" Type="'.self::R.'/officeDocument" Target="word/document.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>';
        $files['docProps/core.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>'.$this->text((string) ($look['title'] ?? '')).'</dc:title><dc:creator>'.$this->text((string) ($look['author'] ?? '')).'</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">'.gmdate('Y-m-d\TH:i:s\Z').'</dcterms:created></cp:coreProperties>';
        $type = 'application/vnd.openxmlformats-officedocument.wordprocessingml.';
        $files['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/><Default Extension="jpg" ContentType="image/jpeg"/><Override PartName="/word/document.xml" ContentType="'.$type.'document.main+xml"/><Override PartName="/word/styles.xml" ContentType="'.$type.'styles+xml"/><Override PartName="/word/numbering.xml" ContentType="'.$type.'numbering+xml"/>'
            .(isset($files['word/header1.xml']) ? '<Override PartName="/word/header1.xml" ContentType="'.$type.'header+xml"/>' : '').(isset($files['word/footer1.xml']) ? '<Override PartName="/word/footer1.xml" ContentType="'.$type.'footer+xml"/>' : '').'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>';

        $path = (string) tempnam(sys_get_temp_dir(), 'docx');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        foreach (array_merge(['[Content_Types].xml' => $files['[Content_Types].xml']], $files, $this->media) as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();
        $made = (string) file_get_contents($path);
        @unlink($path);

        return $made;
    }

    private function part(string $root, string $inside): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:'.$root.' xmlns:w="'.self::W.'" xmlns:r="'.self::R.'" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="'.self::A.'" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'.$inside.'</w:'.$root.'>';
    }

    private function text(string $words): string
    {
        // Word refuses a file with a sign that XML does not know.
        return htmlspecialchars((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $words), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function link(string $kind, string $target, bool $isOutside = false): string
    {
        $this->links[] = [$kind, $target, $isOutside];

        return 'rId'.count($this->links);
    }

    /** @param  array<string, mixed>  $now  What the words have from what they stand in. */
    private function blocks(\DOMNode $parent, array $now): string
    {
        $made = '';
        $loose = [];
        $flush = function () use (&$made, &$loose, $now): void {
            if ($loose !== [] && trim(implode('', array_map(fn (\DOMNode $node): string => $node->textContent, $loose))) !== '' || array_filter($loose, fn (\DOMNode $node): bool => in_array($node->nodeName, ['img', 'br'], true)) !== []) {
                $made .= $this->paragraph($loose, $now);
            }
            $loose = [];
        };
        foreach ($parent->childNodes as $node) {
            if (! $node instanceof \DOMElement || ! in_array($node->nodeName, self::BLOCKS, true)) {
                $loose[] = $node;

                continue;
            }
            $flush();
            $made .= $this->block($node, $now);
        }
        $flush();

        return $made;
    }

    /** @param  array<string, mixed>  $now */
    private function block(\DOMElement $node, array $now): string
    {
        $tag = $node->nodeName;
        $classes = preg_split('/\s+/', $node->getAttribute('class')) ?: [];
        if (in_array('page-break', $classes, true)) {
            return '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
        }
        if ($tag === 'hr') {
            return '<w:p><w:pPr><w:pBdr><w:bottom w:val="single" w:sz="6" w:space="1" w:color="777777"/></w:pBdr></w:pPr></w:p>';
        }
        if ($tag === 'table') {
            return $this->table($node, $now);
        }
        if ($tag === 'ul' || $tag === 'ol') {
            return $this->listing($node, $now);
        }
        foreach ([$tag, ...$classes] as $name) {
            $now['style'] = self::STYLE_OF[$name] ?? $now['style'] ?? null;
        }
        $now = $this->dressOf($node, $now);
        $now['box'] = in_array('w-box', $classes, true) || ($now['box'] ?? false);
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement && in_array($child->nodeName, self::BLOCKS, true)) {
                return $this->blocks($node, $now);
            }
        }

        return $this->paragraph(iterator_to_array($node->childNodes), $now);
    }

    /** @param  array<string, mixed>  $now */
    private function listing(\DOMElement $list, array $now): string
    {
        $level = isset($now['list']) ? $now['list'][1] + 1 : 0;
        $type = $list->getAttribute('type');
        // Lists inside a list share its number; a list of its own begins again at one.
        $this->lists[] = [$list->nodeName === 'ul' ? 'ul'.$type : 'ol'.$type, max(1, (int) ($list->getAttribute('start') ?: 1))];
        $id = count($this->lists);
        $made = '';
        foreach ($list->childNodes as $item) {
            if (! $item instanceof \DOMElement) {
                continue;
            }
            if ($item->nodeName !== 'li') {
                $made .= $this->block($item, ['list' => [$id, $level]] + $now);

                continue;
            }
            $inline = [];
            $first = true;
            $say = function () use (&$inline, &$made, &$first, $id, $level, $now, $item): void {
                if ($inline !== [] && ($first || trim(implode('', array_map(fn (\DOMNode $node): string => $node->textContent, $inline))) !== '')) {
                    $made .= $this->paragraph($inline, $this->dressOf($item, ['list' => [$id, $level], 'numbered' => $first] + $now));
                    $first = false;
                }
                $inline = [];
            };
            foreach ($item->childNodes as $child) {
                if ($child instanceof \DOMElement && in_array($child->nodeName, ['ul', 'ol', 'table'], true)) {
                    $say();
                    $made .= $this->block($child, ['list' => [$id, $level]] + $now);
                } elseif ($child instanceof \DOMElement && in_array($child->nodeName, self::BLOCKS, true)) {
                    $say();
                    $inline = iterator_to_array($child->childNodes);
                    $say();
                } else {
                    $inline[] = $child;
                }
            }
            $inline === [] && $first ? $made .= $this->paragraph([], ['list' => [$id, $level], 'numbered' => true] + $now) : $say();
        }

        return $made;
    }

    /** @param  array<string, mixed>  $now */
    private function table(\DOMElement $table, array $now): string
    {
        $isPlain = str_contains($table->getAttribute('class'), 'w-plain');
        $rows = [];
        $walk = function (\DOMElement $in) use (&$walk, &$rows): void {
            foreach ($in->childNodes as $child) {
                if ($child instanceof \DOMElement) {
                    $child->nodeName === 'tr' ? $rows[] = $child : (in_array($child->nodeName, ['tbody', 'thead', 'tfoot'], true) && $walk($child));
                }
            }
        };
        $walk($table);
        // Cells that go over several rows leave a place in the rows under them.
        $held = [];
        $grid = [];
        $most = 1;
        foreach ($rows as $y => $row) {
            $x = 0;
            $line = [];
            foreach ($row->childNodes as $cell) {
                if (! $cell instanceof \DOMElement || ! in_array($cell->nodeName, ['td', 'th'], true)) {
                    continue;
                }
                while (isset($held[$y][$x])) {
                    $line[] = $held[$y][$x];
                    $x += $held[$y][$x][1];
                }
                [$across, $down] = [max(1, min(60, (int) $cell->getAttribute('colspan'))), max(1, min(500, (int) $cell->getAttribute('rowspan')))];
                for ($more = 1; $more < $down; $more++) {
                    $held[$y + $more][$x] = [null, $across, 'continue'];
                }
                $line[] = [$cell, $across, $down > 1 ? 'restart' : null];
                $x += $across;
            }
            while (isset($held[$y][$x])) {
                $line[] = $held[$y][$x];
                $x += $held[$y][$x][1];
            }
            $grid[] = $line;
            $most = max($most, $x);
        }
        $mm = fn (string $side, int $else): float => (float) ($this->look[$side] ?? $else);
        $room = (int) round((((($this->look['orientation'] ?? '') === 'landscape') ? 297 : 210) - $mm('left', 25) - $mm('right', 20)) * 56.6929);
        $share = preg_match('/(?:^|;)\s*width:\s*([\d.]+)%/', $table->getAttribute('style'), $match) ? min(1, max(.1, (float) $match[1] / 100)) : 1;
        $each = (int) ($room * $share / $most);
        $line = fn (string $side): string => '<w:'.$side.' w:val="'.($isPlain ? 'nil' : 'single').'"'.($isPlain ? '' : ' w:sz="4" w:space="0" w:color="000000"').'/>';
        $made = '<w:tbl><w:tblPr><w:tblW w:w="'.(int) ($share * 5000).'" w:type="pct"/><w:tblBorders>'.implode('', array_map($line, ['top', 'left', 'bottom', 'right', 'insideH', 'insideV'])).'</w:tblBorders><w:tblCellMar><w:left w:w="100" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>'.str_repeat('<w:gridCol w:w="'.$each.'"/>', $most).'</w:tblGrid>';
        unset($now['list'], $now['numbered']);
        foreach ($grid as $row) {
            $made .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
            foreach ($row as [$cell, $across, $join]) {
                $style = $cell ? $this->css($cell->getAttribute('style')) : [];
                $width = isset($style['width']) && str_ends_with($style['width'], '%') ? (int) ($room * $share * (float) $style['width'] / 100) : $each * $across;
                $fill = $this->colour($style['background-color'] ?? $style['background'] ?? '') ?? ($cell?->nodeName === 'th' && ! $isPlain ? 'EBEBEB' : null);
                $inside = $cell ? $this->blocks($cell, ($cell->nodeName === 'th' ? ['bold' => true] : []) + ['tight' => true] + $this->dressOf($cell, $now, true)) : '';
                // Word wants a paragraph at the end of every cell.
                $made .= '<w:tc><w:tcPr><w:tcW w:w="'.$width.'" w:type="dxa"/>'.($across > 1 ? '<w:gridSpan w:val="'.$across.'"/>' : '').($join ? '<w:vMerge'.($join === 'restart' ? ' w:val="restart"' : '').'/>' : '').($fill ? '<w:shd w:val="clear" w:color="auto" w:fill="'.$fill.'"/>' : '')
                    .(in_array($style['vertical-align'] ?? '', ['middle', 'bottom'], true) ? '<w:vAlign w:val="'.($style['vertical-align'] === 'middle' ? 'center' : 'bottom').'"/>' : '').'</w:tcPr>'.($inside === '' || str_ends_with($inside, '</w:tbl>') ? $inside.'<w:p/>' : $inside).'</w:tc>';
            }
            $made .= ($row === [] ? '<w:tc><w:p/></w:tc>' : '').'</w:tr>';
        }

        return $grid === [] ? '' : $made.'</w:tbl><w:p><w:pPr><w:spacing w:after="60"/></w:pPr></w:p>';
    }

    /**
     * @param  list<\DOMNode>  $nodes
     * @param  array<string, mixed>  $now
     */
    private function paragraph(array $nodes, array $now): string
    {
        $about = '';
        $about .= isset($now['style']) ? '<w:pStyle w:val="'.$now['style'].'"/>' : (isset($now['list']) ? '<w:pStyle w:val="ListParagraph"/>' : '');
        if (isset($now['list'])) {
            $about .= ($now['numbered'] ?? true) ? '<w:numPr><w:ilvl w:val="'.min(8, $now['list'][1]).'"/><w:numId w:val="'.$now['list'][0].'"/></w:numPr>' : '';
        }
        if ($now['box'] ?? false) {
            $about .= '<w:pBdr>'.implode('', array_map(fn (string $side): string => '<w:'.$side.' w:val="single" w:sz="4" w:space="6" w:color="000000"/>', ['top', 'left', 'bottom', 'right'])).'</w:pBdr>';
        }
        $space = (isset($now['before']) ? ' w:before="'.$now['before'].'"' : '').(isset($now['after']) ? ' w:after="'.$now['after'].'"' : (($now['tight'] ?? false) ? ' w:after="40"' : '')).(isset($now['line']) ? ' w:line="'.$now['line'].'" w:lineRule="auto"' : '');
        $about .= $space === '' ? '' : '<w:spacing'.$space.'/>';
        if (isset($now['list']) && ! ($now['numbered'] ?? true)) {
            $about .= '<w:ind w:left="'.(720 * ($now['list'][1] + 1)).'"/>';
        } elseif (($now['indent'] ?? 0) || ($now['first'] ?? 0)) {
            $about .= '<w:ind'.(($now['indent'] ?? 0) ? ' w:left="'.$now['indent'].'"' : '').(($now['first'] ?? 0) > 0 ? ' w:firstLine="'.$now['first'].'"' : (($now['first'] ?? 0) < 0 ? ' w:hanging="'.-$now['first'].'"' : '')).'/>';
        }
        $about .= isset($now['align']) ? '<w:jc w:val="'.$now['align'].'"/>' : '';
        $words = implode('', array_map(fn (\DOMNode $node): string => $this->run($node, $now), $nodes));

        return '<w:p>'.($about === '' ? '' : '<w:pPr>'.$about.'</w:pPr>').$words.'</w:p>';
    }

    /** @param  array<string, mixed>  $now */
    private function run(\DOMNode $node, array $now): string
    {
        if ($node instanceof \DOMText) {
            $words = (string) preg_replace('/[\r\n\t ]+/', ' ', $node->nodeValue ?? '');

            return $words === '' ? '' : '<w:r>'.$this->dress($now).'<w:t xml:space="preserve">'.$this->text($words).'</w:t></w:r>';
        }
        if (! $node instanceof \DOMElement) {
            return '';
        }
        if ($node->nodeName === 'br') {
            // The last one in a line only holds the line open.
            return $node->nextSibling ? '<w:r><w:br/></w:r>' : '';
        }
        if ($node->nodeName === 'img') {
            return $this->image($node);
        }
        $now = $this->dressOf($node, $now);
        $inside = fn (array $now): string => implode('', array_map(fn (\DOMNode $child): string => $this->run($child, $now), iterator_to_array($node->childNodes)));
        if ($node->nodeName === 'a' && preg_match('#^(https?://|mailto:|tel:)#i', $node->getAttribute('href'))) {
            return '<w:hyperlink r:id="'.$this->link('hyperlink', $node->getAttribute('href'), true).'">'.$inside(['colour' => '1F4E9E', 'underline' => true] + $now).'</w:hyperlink>';
        }

        return $inside($now);
    }

    /** @param  array<string, mixed>  $now */
    private function dress(array $now): string
    {
        $made = (isset($now['font']) ? '<w:rFonts w:ascii="'.$this->text($now['font']).'" w:hAnsi="'.$this->text($now['font']).'" w:cs="'.$this->text($now['font']).'"/>' : '')
            .(isset($now['bold']) ? '<w:b'.($now['bold'] ? '' : ' w:val="0"').'/>' : '').(isset($now['italic']) ? '<w:i'.($now['italic'] ? '' : ' w:val="0"').'/>' : '').(($now['caps'] ?? false) ? '<w:caps/>' : '').(($now['strike'] ?? false) ? '<w:strike/>' : '')
            .(isset($now['colour']) ? '<w:color w:val="'.$now['colour'].'"/>' : '').(isset($now['size']) ? '<w:sz w:val="'.$now['size'].'"/><w:szCs w:val="'.$now['size'].'"/>' : '').(($now['underline'] ?? false) ? '<w:u w:val="single"/>' : '')
            .(isset($now['marker']) ? '<w:shd w:val="clear" w:color="auto" w:fill="'.$now['marker'].'"/>' : '').(isset($now['raised']) ? '<w:vertAlign w:val="'.$now['raised'].'"/>' : '');

        return $made === '' ? '' : '<w:rPr>'.$made.'</w:rPr>';
    }

    /**
     * @param  array<string, mixed>  $now
     * @return array<string, mixed>
     */
    private function dressOf(\DOMElement $node, array $now, bool $isCell = false): array
    {
        $tag = $node->nodeName;
        $now = match ($tag) {
            'b', 'strong' => ['bold' => true] + $now, 'i', 'em' => ['italic' => true] + $now, 'u' => ['underline' => true] + $now, 's', 'strike' => ['strike' => true] + $now,
            'sub' => ['raised' => 'subscript'] + $now, 'sup' => ['raised' => 'superscript'] + $now, 'code', 'pre' => ['font' => 'Courier New'] + $now, default => $now,
        };
        if ($tag === 'font') {
            $now = array_filter(['font' => $node->getAttribute('face') ?: null, 'colour' => $this->colour($node->getAttribute('color'))]) + $now;
        }
        $twips = function (string $value): ?int {
            if (! preg_match('/^(-?[\d.]+)(pt|px|mm|cm|em|rem)?$/', trim($value), $match)) {
                return null;
            }

            return (int) round((float) $match[1] * ['pt' => 20, 'px' => 15, 'mm' => 56.7, 'cm' => 567, 'em' => 20 * ($this->look['points'] ?? 11), 'rem' => 240][$match[2] ?? 'px']);
        };
        foreach ($this->css($node->getAttribute('style')) as $name => $value) {
            $set = match ($name) {
                'font-weight' => ['bold' => $value === 'bold' || $value === 'bolder' || (int) $value >= 600], 'font-style' => ['italic' => $value === 'italic'],
                'text-decoration', 'text-decoration-line' => array_filter(['underline' => str_contains($value, 'underline'), 'strike' => str_contains($value, 'line-through')]),
                'color' => ($colour = $this->colour($value)) ? ['colour' => $colour] : [], 'background-color', 'background' => ! $isCell && ($colour = $this->colour($value)) ? ['marker' => $colour] : [],
                'font-family' => ['font' => trim(explode(',', $value)[0], " \"'")], 'font-size' => ($size = $this->points($value)) ? ['size' => (int) round($size * 2)] : [],
                'text-transform' => $value === 'uppercase' ? ['caps' => true] : [], 'vertical-align' => match ($value) {
                    'super' => ['raised' => 'superscript'], 'sub' => ['raised' => 'subscript'], default => []
                },
                'text-align' => isset(['left' => 1, 'start' => 1, 'center' => 1, 'right' => 1, 'end' => 1, 'justify' => 1][$value]) ? ['align' => ['center' => 'center', 'right' => 'right', 'end' => 'right', 'justify' => 'both'][$value] ?? 'left'] : [],
                'line-height' => is_numeric($value) ? ['line' => (int) round((float) $value * 240)] : [], 'margin-left', 'padding-left' => $isCell ? [] : ['indent' => max(0, (int) $twips($value)) + ($now['indent'] ?? 0)],
                'margin-top' => ['before' => max(0, (int) $twips($value))], 'margin-bottom' => ['after' => max(0, (int) $twips($value))], 'text-indent' => ['first' => (int) $twips($value)], default => [],
            };
            $now = $set + $now;
        }

        return $now;
    }

    /** @return array<string, string> */
    private function css(string $style): array
    {
        $rules = [];
        foreach (explode(';', $style) as $rule) {
            if (str_contains($rule, ':')) {
                [$name, $value] = explode(':', $rule, 2);
                $rules[strtolower(trim($name))] = trim(str_replace('&quot;', '"', $value));
            }
        }

        return $rules;
    }

    private function points(string $value): ?float
    {
        return preg_match('/^([\d.]+)(pt|px|em|%)$/', $value, $match) ? min(400, (float) $match[1] * ['pt' => 1, 'px' => .75, 'em' => $this->look['points'] ?? 11, '%' => ($this->look['points'] ?? 11) / 100][$match[2]]) : null;
    }

    private function colour(string $value): ?string
    {
        $value = strtolower(trim($value));
        if (preg_match('/^#([0-9a-f]{6})$/', $value, $match)) {
            return strtoupper($match[1]);
        }
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $match)) {
            return strtoupper($match[1].$match[1].$match[2].$match[2].$match[3].$match[3]);
        }
        if (preg_match('/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)(?:[\s,\/]+([\d.]+))?/', $value, $match)) {
            return isset($match[4]) && (float) $match[4] === 0.0 ? null : sprintf('%02X%02X%02X', min(255, (int) $match[1]), min(255, (int) $match[2]), min(255, (int) $match[3]));
        }

        return ['black' => '000000', 'white' => 'FFFFFF', 'red' => 'FF0000', 'green' => '008000', 'blue' => '0000FF', 'yellow' => 'FFFF00', 'gray' => '808080', 'grey' => '808080'][$value] ?? null;
    }

    private function image(\DOMElement $node): string
    {
        $contents = ($this->picture)($node->getAttribute('src'));
        $size = $contents ? @getimagesizefromstring($contents) : false;
        if (! $size || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            return '';
        }
        $number = count($this->media) + 1;
        $name = "media/image{$number}.".($size[2] === IMAGETYPE_PNG ? 'png' : 'jpg');
        $this->media['word/'.$name] = $contents;
        $id = $this->link('image', $name);
        // Word measures pictures in 9525 to a dot; none is wider than the words.
        $style = $this->css($node->getAttribute('style'));
        $room = (int) (((($this->look['orientation'] ?? '') === 'landscape' ? 297 : 210) - ($this->look['left'] ?? 25) - ($this->look['right'] ?? 20)) * 36000);
        $wide = str_contains($node->getAttribute('class'), 'w-passport') ? 1_260_000 : (preg_match('/^([\d.]+)(px|%)$/', $style['width'] ?? ($node->getAttribute('width') ? $node->getAttribute('width').'px' : ''), $match) ? ($match[2] === '%' ? $room * (float) $match[1] / 100 : (float) $match[1] * 9525) : $size[0] * 9525);
        $wide = (int) max(9525, min($room, $wide));
        $high = (int) ($wide * $size[1] / $size[0]);
        $alt = $this->text($node->getAttribute('alt') ?: 'Picture');
        $drawn = '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="'.$number.'" name="Picture '.$number.'"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="'.$id.'"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$wide.'" cy="'.$high.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic>';
        $float = $style['float'] ?? '';
        if (! in_array($float, ['left', 'right'], true)) {
            return '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="'.$wide.'" cy="'.$high.'"/><wp:docPr id="'.$number.'" name="Picture '.$number.'" descr="'.$alt.'"/>'.$drawn.'</wp:inline></w:drawing></w:r>';
        }

        return '<w:r><w:drawing><wp:anchor distT="0" distB="72000" distL="114300" distR="114300" simplePos="0" relativeHeight="'.$number.'" behindDoc="0" locked="0" layoutInCell="1" allowOverlap="0"><wp:simplePos x="0" y="0"/><wp:positionH relativeFrom="column"><wp:align>'.$float.'</wp:align></wp:positionH><wp:positionV relativeFrom="paragraph"><wp:posOffset>0</wp:posOffset></wp:positionV><wp:extent cx="'.$wide.'" cy="'.$high.'"/><wp:wrapSquare wrapText="bothSides"/><wp:docPr id="'.$number.'" name="Picture '.$number.'" descr="'.$alt.'"/>'.$drawn.'</wp:anchor></w:drawing></w:r>';
    }

    private function styles(string $font, int $size, int $line): string
    {
        $style = fn (string $id, string $name, string $about, string $dress): string => '<w:style w:type="paragraph" w:styleId="'.$id.'"><w:name w:val="'.$name.'"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr>'.$about.'</w:pPr><w:rPr>'.$dress.'</w:rPr></w:style>';
        $heading = fn (int $level, float $times, int $before, string $more = ''): string => $style("Heading{$level}", "heading {$level}", '<w:keepNext/><w:spacing w:before="'.$before.'" w:after="100" w:line="300" w:lineRule="auto"/><w:outlineLvl w:val="'.($level - 1).'"/>', '<w:b/>'.$more.'<w:sz w:val="'.(int) round($size * $times).'"/>');

        return '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="'.$font.'" w:hAnsi="'.$font.'" w:cs="'.$font.'" w:eastAsia="'.$font.'"/><w:sz w:val="'.$size.'"/><w:szCs w:val="'.$size.'"/><w:lang w:val="en-GB"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="160" w:line="'.$line.'" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults><w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            .$heading(1, 1.45, 280).$heading(2, 1.2, 240).$heading(3, 1.05, 200).$heading(4, 1, 160, '<w:i/>')
            .$style('Title', 'Title', '<w:spacing w:after="160" w:line="288" w:lineRule="auto"/><w:jc w:val="center"/>', '<w:b/><w:sz w:val="'.(int) round($size * 1.75).'"/>').$style('Subtitle', 'Subtitle', '<w:spacing w:after="280"/><w:jc w:val="center"/>', '<w:color w:val="444444"/><w:sz w:val="'.(int) round($size * 1.1).'"/>')
            .$style('Quote', 'Quote', '<w:pBdr><w:left w:val="single" w:sz="18" w:space="8" w:color="999999"/></w:pBdr><w:ind w:left="360"/>', '<w:i/><w:color w:val="333333"/>').$style('ListParagraph', 'List Paragraph', '<w:spacing w:after="60"/>', '');
    }

    private function numbering(): string
    {
        $ways = ['ol' => ['decimal', 'lowerLetter', 'lowerRoman'], 'ola' => ['lowerLetter', 'lowerRoman', 'decimal'], 'olA' => ['upperLetter', 'lowerLetter', 'lowerRoman'], 'oli' => ['lowerRoman', 'lowerLetter', 'decimal'], 'olI' => ['upperRoman', 'upperLetter', 'decimal']];
        $points = ['ul' => ['•', '◦', '▪'], 'ulsquare' => ['▪', '•', '◦'], 'ulcircle' => ['◦', '•', '▪']];
        $made = '';
        foreach ($this->lists as $at => [$kind, $from]) {
            $made .= '<w:abstractNum w:abstractNumId="'.$at.'"><w:multiLevelType w:val="multilevel"/>';
            for ($level = 0; $level < 9; $level++) {
                $isPoint = str_starts_with($kind, 'ul');
                $made .= '<w:lvl w:ilvl="'.$level.'"><w:start w:val="'.$from.'"/><w:numFmt w:val="'.($isPoint ? 'bullet' : ($ways[$kind] ?? $ways['ol'])[$level % 3]).'"/><w:lvlText w:val="'.($isPoint ? ($points[$kind] ?? $points['ul'])[$level % 3] : '%'.($level + 1).'.').'"/><w:lvlJc w:val="left"/><w:pPr><w:ind w:left="'.(720 * ($level + 1)).'" w:hanging="360"/></w:pPr></w:lvl>';
            }
            $made .= '</w:abstractNum>';
        }

        return $made.implode('', array_map(fn (int $at): string => '<w:num w:numId="'.($at + 1).'"><w:abstractNumId w:val="'.$at.'"/></w:num>', array_keys($this->lists)));
    }

    // ---- Reading -------------------------------------------------------------------------------------------------

    /** @var array<string, array<string, mixed>> Style of the file => what it does to the words. */
    private array $known = [];

    /** @var array<string, array<int, string>> Number of a list => kind at each depth. */
    private array $counted = [];

    /** @var array<string, string> */
    private array $targets = [];

    private ?\ZipArchive $zip = null;

    /** @return array{html: string, settings: array<string, mixed>, title: ?string} */
    private function unpack(string $path): array
    {
        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new \DomainException('This is not a Word file (.docx). A file of an older Word (.doc) is opened in Word and saved as .docx first.');
        }
        $total = 0;
        for ($at = 0; $at < $zip->numFiles; $at++) {
            $total += (int) ($zip->statIndex($at)['size'] ?? 0);
        }
        if ($total > self::MOST_BYTES || $zip->numFiles > 3000) {
            $zip->close();
            throw new \DomainException('This file is too large when it is opened.');
        }
        $this->zip = $zip;
        try {
            $document = $this->xml('word/document.xml') ?? throw new \DomainException('There is no text in this file.');
            foreach ($this->xml('word/_rels/document.xml.rels')?->getElementsByTagName('Relationship') ?? [] as $one) {
                $this->targets[$one->getAttribute('Id')] = $one->getAttribute('Target');
            }
            $this->readStyles();
            $this->readNumbering();
            $body = $document->getElementsByTagNameNS(self::W, 'body')->item(0) ?? throw new \DomainException('There is no text in this file.');
            $html = $this->readBlocks($body);
            $title = $this->xml('docProps/core.xml')?->getElementsByTagNameNS('http://purl.org/dc/elements/1.1/', 'title')->item(0)?->textContent;

            return ['html' => $html, 'settings' => $this->readPage($body), 'title' => filled($title) ? trim($title) : null];
        } finally {
            $zip->close();
            $this->zip = null;
        }
    }

    private function xml(string $name): ?\DOMDocument
    {
        $contents = $this->zip?->getFromName($name);
        // A document of Word never declares its own entities; one that does wants something else.
        if (! is_string($contents) || stripos($contents, '<!DOCTYPE') !== false || stripos($contents, '<!ENTITY') !== false) {
            return null;
        }
        $page = new \DOMDocument;
        $before = libxml_use_internal_errors(true);
        $isRead = $page->loadXML($contents, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($before);

        return $isRead ? $page : null;
    }

    private function child(?\DOMElement $of, string ...$names): ?\DOMElement
    {
        foreach ($names as $name) {
            $found = null;
            foreach ($of->childNodes ?? [] as $node) {
                if ($node instanceof \DOMElement && $node->localName === $name) {
                    $found = $node;
                    break;
                }
            }
            $of = $found;
        }

        return $of;
    }

    private function value(?\DOMElement $of, string $name = 'val'): ?string
    {
        return $of && $of->hasAttributeNS(self::W, $name) ? $of->getAttributeNS(self::W, $name) : null;
    }

    private function readStyles(): void
    {
        $page = $this->xml('word/styles.xml');
        $raw = [];
        foreach ($page?->getElementsByTagNameNS(self::W, 'style') ?? [] as $style) {
            $raw[(string) $this->value($style, 'styleId')] = [strtolower((string) $this->value($this->child($style, 'name'))), $this->value($this->child($style, 'basedOn')), $style];
        }
        foreach (array_keys($raw) as $id) {
            $dress = [];
            $tag = null;
            for ($at = $id, $deep = 0; isset($raw[$at]) && $deep < 10; $at = (string) $raw[$at][1], $deep++) {
                [$name, , $style] = $raw[$at];
                $tag ??= match (true) {
                    (bool) preg_match('/^heading ([1-9])$/', $name, $match) => 'h'.min(4, (int) $match[1]), $name === 'title' => 'w-title', $name === 'subtitle' => 'w-subtitle', in_array($name, ['quote', 'intense quote'], true) => 'w-quote', default => null,
                };
                $dress += $this->readDress($this->child($style, 'rPr')) + $this->readLine($this->child($style, 'pPr'));
            }
            // A heading brings its own look here.
            $this->known[$id] = ['tag' => $tag] + ($tag ? array_intersect_key($dress, ['text-align' => 1]) : $dress);
        }
    }

    private function readNumbering(): void
    {
        $page = $this->xml('word/numbering.xml');
        $kinds = [];
        foreach ($page?->getElementsByTagNameNS(self::W, 'abstractNum') ?? [] as $one) {
            foreach ($one->getElementsByTagNameNS(self::W, 'lvl') as $level) {
                $kinds[(string) $this->value($one, 'abstractNumId')][(int) $this->value($level, 'ilvl')] = (string) $this->value($this->child($level, 'numFmt'));
            }
        }
        foreach ($page?->getElementsByTagNameNS(self::W, 'num') ?? [] as $one) {
            $this->counted[(string) $this->value($one, 'numId')] = $kinds[(string) $this->value($this->child($one, 'abstractNumId'))] ?? [];
        }
    }

    /** @return array<string, mixed> */
    private function readPage(\DOMElement $body): array
    {
        $section = null;
        foreach ($body->getElementsByTagNameNS(self::W, 'sectPr') as $one) {
            $section = $one;
        }
        if (! $section) {
            return [];
        }
        $settings = ['letterhead' => false, 'numbers' => 'none'];
        $mm = fn (?string $twips): float => round((float) $twips / 56.6929, 1);
        if ($size = $this->child($section, 'pgSz')) {
            [$wide, $high] = [$mm($this->value($size, 'w')), $mm($this->value($size, 'h'))];
            $settings['orientation'] = $wide > $high ? 'landscape' : 'portrait';
            [$wide, $high] = [min($wide, $high), max($wide, $high)];
            $settings['size'] = collect(['A4' => [210, 297], 'A5' => [148, 210], 'Letter' => [215.9, 279.4], 'Legal' => [215.9, 355.6]])->map(fn (array $one): float => abs($one[0] - $wide) + abs($one[1] - $high))->sort()->keys()->first();
        }
        if ($margins = $this->child($section, 'pgMar')) {
            foreach (['top', 'right', 'bottom', 'left'] as $side) {
                $settings[$side] = (int) min(60, max(5, round(abs($mm($this->value($margins, $side))))));
            }
        }
        foreach (['headerReference' => 'header', 'footerReference' => 'footer'] as $tag => $name) {
            foreach ($section->getElementsByTagNameNS(self::W, $tag) as $one) {
                $part = $this->xml('word/'.ltrim($this->targets[$one->getAttributeNS(self::R, 'id')] ?? '', '/'));
                if ($part && ($this->value($one, 'type') ?? 'default') === 'default') {
                    $code = implode(' ', array_map(fn (\DOMElement $field): string => $field->textContent, iterator_to_array($part->getElementsByTagNameNS(self::W, 'instrText'))));
                    str_contains($code, 'PAGE') && $settings['numbers'] = str_contains($code, 'NUMPAGES') ? 'of' : 'plain';
                    $words = trim(implode(' ', array_filter(array_map(fn (\DOMElement $line): string => trim(implode('', array_map(fn (\DOMElement $text): string => $text->textContent, iterator_to_array($line->getElementsByTagNameNS(self::W, 't'))))), iterator_to_array($part->getElementsByTagNameNS(self::W, 'p'))))));
                    $settings[$name] = str_contains($code, 'PAGE') ? trim((string) preg_replace('/\b(Page|Ukurasa)?\s*\d+(\s*(of|kati ya|\/)\s*\d+)?\s*$/iu', '', $words)) : mb_substr($words, 0, 200);
                }
            }
        }
        $defaults = $this->child($this->xml('word/styles.xml')?->documentElement, 'docDefaults', 'rPrDefault', 'rPr');
        if ($points = (float) $this->value($this->child($defaults, 'sz')) / 2) {
            $settings['points'] = min(24, max(8, $points));
        }
        $line = (float) $this->value($this->child($this->xml('word/styles.xml')?->documentElement, 'docDefaults', 'pPrDefault', 'pPr', 'spacing'), 'line');
        $settings['spacing'] = $line ? min(3, max(1, round($line / 240, 2))) : 1.15;
        $font = (string) $this->value($this->child($defaults, 'rFonts'), 'ascii');
        $settings['font'] = $this->font($font) ?? 'Arial';

        return $settings;
    }

    /** The nearest font that is here. */
    private function font(string $name): ?string
    {
        return match (true) {
            $name === '' => null, (bool) preg_match('/poppins/i', $name) => 'Poppins', (bool) preg_match('/times|cambria|georgia|garamond|book|roman|serif(?!.*sans)/i', $name) && ! preg_match('/sans/i', $name) => 'Times New Roman',
            (bool) preg_match('/courier|consolas|mono/i', $name) => 'Courier New', (bool) preg_match('/dejavu|verdana|tahoma/i', $name) => 'DejaVu Sans', default => 'Arial',
        };
    }

    /** @return array<string, string> */
    private function readDress(?\DOMElement $about): array
    {
        $dress = [];
        foreach ($about->childNodes ?? [] as $one) {
            if (! $one instanceof \DOMElement) {
                continue;
            }
            $value = $this->value($one);
            $isOn = ! in_array($value, ['0', 'false', 'none', 'off'], true);
            $dress += match ($one->localName) {
                'b' => ['font-weight' => $isOn ? 'bold' : 'normal'], 'i' => ['font-style' => $isOn ? 'italic' : 'normal'], 'u' => $isOn ? ['underline' => '1'] : [], 'strike', 'dstrike' => $isOn ? ['strike' => '1'] : [],
                'color' => preg_match('/^[0-9A-Fa-f]{6}$/', (string) $value) && $value !== '000000' ? ['color' => '#'.$value] : [], 'sz' => ['font-size' => rtrim(rtrim(number_format(min(200, (float) $value / 2), 1, '.', ''), '0'), '.').'pt'],
                'rFonts' => ($font = $this->font((string) $this->value($one, 'ascii'))) ? ['font-family' => $font] : [], 'highlight' => $isOn ? ['background-color' => ['yellow' => '#ffff00', 'green' => '#00ff00', 'cyan' => '#00ffff', 'magenta' => '#ff00ff', 'lightGray' => '#d3d3d3', 'red' => '#ff0000'][$value] ?? '#ffff00'] : [],
                'shd' => preg_match('/^[0-9A-Fa-f]{6}$/', (string) $this->value($one, 'fill')) && strtoupper((string) $this->value($one, 'fill')) !== 'FFFFFF' ? ['background-color' => '#'.$this->value($one, 'fill')] : [],
                'vertAlign' => in_array($value, ['superscript', 'subscript'], true) ? ['raised' => $value] : [], 'caps' => $isOn ? ['text-transform' => 'uppercase'] : [], default => [],
            };
        }

        return $dress;
    }

    /** @return array<string, string> */
    private function readLine(?\DOMElement $about): array
    {
        $dress = [];
        if ($align = $this->value($this->child($about, 'jc'))) {
            $dress['text-align'] = ['center' => 'center', 'right' => 'right', 'end' => 'right', 'both' => 'justify'][$align] ?? 'left';
        }
        if ($indent = $this->child($about, 'ind')) {
            $left = (float) ($this->value($indent, 'left') ?? $this->value($indent, 'start'));
            $left > 0 && $dress['margin-left'] = round($left / 20).'pt';
            $first = (float) $this->value($indent, 'firstLine') - (float) $this->value($indent, 'hanging');
            $first != 0 && $dress['text-indent'] = round($first / 20).'pt';
        }
        if ($space = $this->child($about, 'spacing')) {
            $line = (float) $this->value($space, 'line');
            $line > 0 && in_array($this->value($space, 'lineRule') ?? 'auto', ['auto'], true) && $dress['line-height'] = (string) round($line / 240, 2);
            foreach (['before' => 'margin-top', 'after' => 'margin-bottom'] as $side => $name) {
                $this->value($space, $side) !== null && $dress[$name] = round((float) $this->value($space, $side) / 20, 1).'pt';
            }
        }

        return $dress;
    }

    private function readBlocks(\DOMElement $in): string
    {
        $made = '';
        $open = [];
        $close = function (int $to) use (&$open, &$made): void {
            while (count($open) > $to) {
                $made .= '</li></'.array_pop($open)[0].'>';
            }
        };
        foreach ($in->childNodes as $node) {
            if (! $node instanceof \DOMElement) {
                continue;
            }
            if ($node->localName === 'sdt') {
                $close(0);
                $inner = $this->child($node, 'sdtContent');
                $made .= $inner ? $this->readBlocks($inner) : '';
            } elseif ($node->localName === 'tbl') {
                $close(0);
                $made .= $this->readTable($node);
            } elseif ($node->localName === 'p') {
                $about = $this->child($node, 'pPr');
                $style = $this->known[(string) $this->value($this->child($about, 'pStyle'))] ?? [];
                $number = (string) $this->value($this->child($about, 'numPr', 'numId'));
                if ($number !== '' && $number !== '0' && ! ($style['tag'] ?? null)) {
                    $level = min(8, (int) $this->value($this->child($about, 'numPr', 'ilvl')));
                    $kind = $this->counted[$number][$level] ?? 'decimal';
                    $tag = in_array($kind, ['bullet', 'none'], true) ? 'ul' : 'ol';
                    if (count($open) > $level + 1 || (count($open) === $level + 1 && ($open[$level][0] !== $tag || ($level === 0 && $open[0][1] !== $number)))) {
                        $close(count($open) > $level + 1 && $open[$level][0] === $tag ? $level + 1 : $level);
                    }
                    if (count($open) === $level + 1) {
                        $made .= '</li><li>';
                    }
                    while (count($open) < $level + 1) {
                        $type = $tag === 'ol' ? (['lowerLetter' => 'a', 'upperLetter' => 'A', 'lowerRoman' => 'i', 'upperRoman' => 'I'][$kind] ?? '') : '';
                        $made .= "<{$tag}".($type === '' ? '' : " type=\"{$type}\"").'><li>';
                        $open[] = [$tag, $number];
                    }
                    $made .= $this->readRuns($node, $style);

                    continue;
                }
                $close(0);
                $made .= $this->readParagraph($node, $about, $style);
            }
        }
        $close(0);

        return $made;
    }

    /** @param  array<string, mixed>  $style */
    private function readParagraph(\DOMElement $node, ?\DOMElement $about, array $style): string
    {
        $words = $this->readRuns($node, $style);
        $line = $this->child($about, 'pBdr', 'bottom');
        if ($words === '' && $line && $this->value($line) !== 'nil') {
            return '<hr>';
        }
        $before = $this->child($about, 'pageBreakBefore') && ! in_array($this->value($this->child($about, 'pageBreakBefore')), ['0', 'false'], true) ? '<div class="page-break"></div>' : '';
        $css = $this->readLine($about) + array_intersect_key($style, array_flip(['text-align', 'margin-left', 'text-indent', 'line-height', 'margin-top', 'margin-bottom']));
        $tag = $style['tag'] ?? null;
        $isHeading = $tag && str_starts_with($tag, 'h');
        $dress = implode(';', array_map(fn (string $name, string $value): string => "{$name}:{$value}", array_keys($css), $css));
        // A page break stands between paragraphs here, not inside one.
        $parts = explode('<div class="page-break"></div>', $words);
        $made = [];
        foreach ($parts as $at => $part) {
            if ($part === '' && count($parts) > 1) {
                continue;
            }
            $made[$at] = '<'.($isHeading ? $tag : 'p').($tag && ! $isHeading ? ' class="'.$tag.'"' : '').($dress === '' ? '' : ' style="'.$dress.'"').'>'.($part === '' ? '<br>' : $part).'</'.($isHeading ? $tag : 'p').'>';
        }
        $whole = '';
        foreach (array_keys($parts) as $at) {
            $whole .= ($at > 0 ? '<div class="page-break"></div>' : '').($made[$at] ?? '');
        }

        return $before.$whole;
    }

    /** @param  array<string, mixed>  $style */
    private function readRuns(\DOMElement $in, array $style): string
    {
        $made = '';
        foreach ($in->childNodes as $node) {
            if (! $node instanceof \DOMElement) {
                continue;
            }
            if ($node->localName === 'hyperlink') {
                $address = $this->targets[$node->getAttributeNS(self::R, 'id')] ?? '';
                $inside = $this->readRuns($node, $style);
                $made .= preg_match('#^(https?://|mailto:|tel:)#i', $address) ? '<a href="'.e($address).'">'.$inside.'</a>' : $inside;
            } elseif (in_array($node->localName, ['ins', 'smartTag', 'fldSimple'], true)) {
                $made .= $this->readRuns($node, $style);
            } elseif ($node->localName === 'sdt') {
                $made .= ($inner = $this->child($node, 'sdtContent')) ? $this->readRuns($inner, $style) : '';
            } elseif ($node->localName === 'r') {
                $made .= $this->readRun($node, $style);
            }
        }

        return $made;
    }

    /** @param  array<string, mixed>  $style */
    private function readRun(\DOMElement $run, array $style): string
    {
        $words = '';
        foreach ($run->childNodes as $node) {
            if (! $node instanceof \DOMElement) {
                continue;
            }
            $words .= match ($node->localName) {
                't' => e($node->textContent), 'tab' => '&emsp;', 'noBreakHyphen' => '-', 'cr' => '<br>', 'br' => $this->value($node, 'type') === 'page' ? '<div class="page-break"></div>' : '<br>', 'drawing', 'pict' => $this->readPicture($node), default => '',
            };
        }
        if ($words === '' || $words === '<div class="page-break"></div>') {
            return $words;
        }
        $known = $this->known[(string) $this->value($this->child($run, 'rPr', 'rStyle'))] ?? [];
        $css = $this->readDress($this->child($run, 'rPr')) + array_diff_key($known, ['tag' => 1]) + array_diff_key($style, array_flip(['tag', 'text-align', 'margin-left', 'text-indent', 'line-height', 'margin-top', 'margin-bottom']));
        foreach (['font-weight' => ['bold', 'b'], 'font-style' => ['italic', 'i'], 'underline' => ['1', 'u'], 'strike' => ['1', 's'], 'raised' => ['superscript', 'sup']] as $name => [$value, $tag]) {
            if (($css[$name] ?? null) === $value) {
                $words = "<{$tag}>{$words}</{$tag}>";
                unset($css[$name]);
            } elseif ($name === 'raised' && isset($css[$name])) {
                $words = "<sub>{$words}</sub>";
            }
        }
        unset($css['underline'], $css['strike'], $css['raised']);
        foreach (['font-weight', 'font-style'] as $name) {
            if (($css[$name] ?? '') === 'normal' && ! ($style['tag'] ?? null)) {
                unset($css[$name]);
            }
        }

        return $css === [] ? $words : '<span style="'.implode(';', array_map(fn (string $name, string $value): string => "{$name}:{$value}", array_keys($css), $css)).'">'.$words.'</span>';
    }

    private function readPicture(\DOMElement $in): string
    {
        $blip = $in->getElementsByTagNameNS(self::A, 'blip')->item(0);
        $target = $blip ? ($this->targets[$blip->getAttributeNS(self::R, 'embed')] ?? '') : '';
        $contents = $target === '' ? false : $this->zip?->getFromName(str_starts_with($target, '/') ? ltrim($target, '/') : 'word/'.$target);
        // Only pictures that can be drawn anew; the drawings of Office itself stay behind.
        $address = is_string($contents) && preg_match('/^(\x89PNG|\xFF\xD8|RIFF|GIF8)/', $contents) ? ($this->picture)($contents) : null;
        if (! $address) {
            return '';
        }
        $extent = $in->getElementsByTagNameNS('http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing', 'extent')->item(0);
        $wide = $extent ? (int) round((int) $extent->getAttribute('cx') / 9525) : 0;
        $align = $in->getElementsByTagNameNS('http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing', 'align')->item(0)?->textContent;
        $css = array_filter([$wide > 0 ? 'width:'.min(1000, $wide).'px' : null, in_array($align, ['left', 'right'], true) ? 'float:'.$align : null]);

        return '<img src="'.e($address).'" alt=""'.($css === [] ? '' : ' style="'.implode(';', $css).'"').'>';
    }

    private function readTable(\DOMElement $table): string
    {
        $rows = [];
        foreach ($table->childNodes as $row) {
            if ($row instanceof \DOMElement && $row->localName === 'tr') {
                $line = [];
                $x = 0;
                foreach ($row->childNodes as $cell) {
                    $cell = $cell instanceof \DOMElement && $cell->localName === 'sdt' ? $this->child($cell, 'sdtContent', 'tc') : $cell;
                    if (! $cell instanceof \DOMElement || $cell->localName !== 'tc') {
                        continue;
                    }
                    $about = $this->child($cell, 'tcPr');
                    $across = max(1, (int) $this->value($this->child($about, 'gridSpan')));
                    $join = $this->child($about, 'vMerge');
                    $line[$x] = ['cell' => $cell, 'across' => $across, 'down' => 1, 'join' => $join ? ($this->value($join) ?? 'continue') : null, 'fill' => $this->value($this->child($about, 'shd'), 'fill')];
                    $x += $across;
                }
                $rows[] = $line;
            }
        }
        foreach ($rows as $y => $line) {
            foreach ($line as $x => $cell) {
                if ($cell['join'] === 'restart') {
                    for ($more = $y + 1; ($rows[$more][$x]['join'] ?? null) === 'continue'; $more++) {
                        $rows[$y][$x]['down']++;
                    }
                }
            }
        }
        $borders = $this->child($table, 'tblPr', 'tblBorders', 'top');
        $isPlain = $borders && in_array($this->value($borders), ['nil', 'none'], true);
        $made = '<table'.($isPlain ? ' class="w-plain"' : '').' style="width:100%"><tbody>';
        foreach ($rows as $line) {
            $made .= '<tr>';
            foreach ($line as $cell) {
                if ($cell['join'] === 'continue') {
                    continue;
                }
                $inside = $this->readBlocks($cell['cell']);
                // One line alone needs no paragraph round it.
                $inside = preg_match('#^<p>(.*)</p>$#s', $inside, $match) && ! str_contains($match[1], '<p') ? $match[1] : $inside;
                $made .= '<td'.($cell['across'] > 1 ? ' colspan="'.$cell['across'].'"' : '').($cell['down'] > 1 ? ' rowspan="'.$cell['down'].'"' : '').(preg_match('/^[0-9A-Fa-f]{6}$/', (string) $cell['fill']) && strtoupper((string) $cell['fill']) !== 'FFFFFF' ? ' style="background-color:#'.$cell['fill'].'"' : '').'>'.($inside === '' ? '<br>' : $inside).'</td>';
            }
            $made .= '</tr>';
        }

        return $made.'</tbody></table>';
    }
}
