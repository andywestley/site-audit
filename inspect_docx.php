<?php
$zip = new ZipArchive();
if ($zip->open($argv[1]) === TRUE) {
    $xml = $zip->getFromName('word/document.xml');
    echo "Length of XML: " . strlen($xml) . " bytes\n";
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    if (!$dom->loadXML($xml)) {
        echo "XML IS INVALID!\n";
        foreach (libxml_get_errors() as $error) {
            echo "Line {$error->line}: {$error->message}\n";
            break; // just first error
        }
    } else {
        echo "XML IS VALID!\n";
    }
    $zip->close();
}
