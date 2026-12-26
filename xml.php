<?php
function export_xml($categories) {
    $xml = new XMLWriter();
    $xml->openMemory();
    $xml->setIndent(true);
    $xml->startDocument('1.0', 'UTF-8');
    $xml->startElement('bookmarks');
    foreach ($categories as $category) {
        $xml->startElement('category');
        $xml->writeAttribute('name', $category);
        foreach (load_category($category) as $entry) {
            $xml->startElement('bookmark');
            foreach (['url', 'title', 'comment'] as $key) {
                $xml->writeElement($key, $entry[$key] ?? '');
            }
            $xml->endElement();
        }
        $xml->endElement();
    }
    $xml->endElement();
    $xml->endDocument();
    return $xml->outputMemory();
}

function parse_backup($source) {
    $invalid = new InvalidArgumentException('Choose a valid Bookmark Manager or XBEL XML export (up to 10 MB).');
    if (!$source || strlen($source) > 10485760 || strpos($source, "\0") !== false) throw $invalid;
    if (stripos($source, '<!DOCTYPE') !== false) {
        $source = preg_replace('~<!DOCTYPE\s+xbel\s+PUBLIC\s+"\+//IDN python\.org//DTD XML Bookmark Exchange Language 1\.0//EN"\s+"http://www\.python\.org/topics/xml/dtds/xbel-1\.0\.dtd"\s*>~i',
            '', $source, 1, $doctypeRemoved);
        if ($doctypeRemoved !== 1 || stripos($source, '<!DOCTYPE') !== false) throw $invalid;
    }
    $root = @simplexml_load_string($source, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
    if ($root === false || $root->getDocNamespaces(true)) throw $invalid;
    if ($root->getName() === 'xbel') return parse_xbel_backup($root, $invalid);
    if ($root->getName() !== 'bookmarks') throw $invalid;
    $groups = [];
    foreach ($root->children() as $category) {
        $name = (string)$category['name'];
        if ($category->getName() !== 'category' || trim($name) === '' ||
            mb_strlen($name) > 255) throw $invalid;
        $items = [];
        foreach ($category->children() as $node) {
            if ($node->getName() !== 'bookmark' || count($node->children()) !== 3) throw $invalid;
            $entry = [];
            foreach (['url', 'title', 'comment'] as $field) {
                if (!isset($node->$field) || count($node->$field->children())) throw $invalid;
                $entry[$field] = (string)$node->$field;
            }
            $items[] = $entry;
        }
        $groups[] = [$name, $items];
    }
    return $groups;
}

function parse_xbel_backup($root, $invalid) {
    $groups = [];
    $bookmark_entry = function ($bookmark) use ($invalid) {
        $url = (string)$bookmark['href'];
        if ($url === '') throw $invalid;
        return [
            'url' => $url,
            'title' => (string)$bookmark->title,
            'comment' => (string)$bookmark->desc,
        ];
    };
    $parse_folder = function ($folder, $parent) use (&$parse_folder, &$groups, $bookmark_entry, $invalid) {
        $name = trim((string)$folder->title);
        if ($name === '') throw $invalid;
        $name = $parent === '' ? $name : $parent . ' / ' . $name;
        if (mb_strlen($name) > 255) throw $invalid;
        $items = [];
        foreach ($folder->children() as $node) {
            if ($node->getName() === 'bookmark') {
                $items[] = $bookmark_entry($node);
            }
        }
        $groups[] = [$name, $items];
        foreach ($folder->children() as $node) {
            if ($node->getName() === 'folder') $parse_folder($node, $name);
        }
    };

    $root_items = [];
    foreach ($root->children() as $node) {
        if ($node->getName() === 'bookmark') {
            $root_items[] = $bookmark_entry($node);
        } elseif ($node->getName() === 'folder') {
            $parse_folder($node, '');
        }
    }
    if ($root_items) $groups[] = ['Imported Bookmarks', $root_items];
    return $groups;
}

function import_backup($source, $index) {
    $groups = parse_backup($source);
    $failure = new RuntimeException('Import interrupted. Check the database connection. Some categories may have been saved.');
    foreach ($groups as [$name, $entries]) {
        $items = load_category($name);
        $seen = [];
        foreach ($items as $item) {
            $seen[$item['url'] !== '' ? 'url:' . $item['url'] : 'note:' . $item['comment']] = true;
        }
        foreach ($entries as $entry) {
            $key = $entry['url'] !== '' ? 'url:' . $entry['url'] : 'note:' . $entry['comment'];
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $items[] = $entry;
        }
        if (!save_category($name, $items)) throw $failure;
        if (!in_array($name, $index['order'], true)) $index['order'][] = $name;
    }
    if (!save_index($index)) throw $failure;
}
