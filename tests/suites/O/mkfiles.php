<?php
// Group O test files (generated, invented content only). Usage: require this file; call hzo_make_files($dir).

function hzo_pdf(array $objs, string $trailerExtra = ''): string {
    // $objs: list of object bodies (1-based numbering). Object 1 must be the Catalog.
    $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offs = [];
    foreach ($objs as $i => $body) {
        $offs[$i + 1] = strlen($out);
        $out .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
    }
    $xref = strlen($out);
    $n = count($objs) + 1;
    $out .= "xref\n0 $n\n0000000000 65535 f \n";
    for ($i = 1; $i < $n; $i++) $out .= sprintf("%010d 00000 n \n", $offs[$i]);
    $out .= "trailer\n<< /Size $n /Root 1 0 R$trailerExtra >>\nstartxref\n$xref\n%%EOF\n";
    return $out;
}

function hzo_stream(string $data, string $dict = ''): string {
    return '<< /Length ' . strlen($data) . $dict . " >>\nstream\n" . $data . "\nendstream";
}

function hzo_text_pdf(array $lines): string {
    $c = "BT\n/F1 11 Tf\n14 TL\n72 760 Td\n";
    foreach ($lines as $l) {
        $c .= '(' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $l) . ") Tj\nT*\n";
    }
    $c .= "ET";
    // pad with comment lines so the file is large enough to cut in half meaningfully
    return hzo_pdf([
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        hzo_stream($c),
    ]);
}

function hzo_image_pdf(): string {
    $px = str_repeat("\x80", 16 * 16);
    return hzo_pdf([
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /XObject << /Im1 4 0 R >> >> /Contents 5 0 R >>',
        hzo_stream($px, ' /Type /XObject /Subtype /Image /Width 16 /Height 16 /ColorSpace /DeviceGray /BitsPerComponent 8'),
        hzo_stream("q 400 0 0 400 100 200 cm /Im1 Do Q"),
    ]);
}

function hzo_encrypted_pdf(): string {
    $junk = '';
    for ($i = 0; $i < 600; $i++) $junk .= chr(random_int(128, 255));
    return hzo_pdf([
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        hzo_stream($junk),
        '<< /Filter /Standard /V 1 /R 2 /O <' . str_repeat('ab', 32) . '> /U <' . str_repeat('cd', 32) . '> /P -44 >>',
    ], ' /Encrypt 6 0 R /ID [<' . str_repeat('01', 16) . '> <' . str_repeat('01', 16) . '>]');
}

function hzo_png(int $w = 2, int $h = 2): string {
    $raw = '';
    for ($y = 0; $y < $h; $y++) { $raw .= "\0" . str_repeat("\x76\x59\xD9", $w); }
    $chunk = static fn(string $t, string $d): string => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));
    return "\x89PNG\r\n\x1A\n" . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)) . $chunk('IDAT', gzcompress($raw)) . $chunk('IEND', '');
}

function hzo_gif(): string {
    return base64_decode('R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==');
}

function hzo_zip(array $entries): string {
    $local = ''; $central = ''; $n = 0;
    foreach ($entries as $name => $data) {
        $crc = crc32($data); $len = strlen($data); $off = strlen($local);
        $local .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0, $crc, $len, $len, strlen($name), 0) . $name . $data;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0, $crc, $len, $len, strlen($name), 0, 0, 0, 0, 0, $off) . $name;
        $n++;
    }
    return $local . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($central), strlen($local), 0);
}

function hzo_docx(array $paras): string {
    $body = '';
    foreach ($paras as $p) $body .= '<w:p><w:r><w:t>' . htmlspecialchars($p, ENT_XML1) . '</w:t></w:r></w:p>';
    return hzo_zip([
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
        'word/document.xml' => '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $body . '</w:body></w:document>',
    ]);
}

function hzo_encrypted_docx(): string {
    // OLE compound file header + directory entry names as an encrypted Office file has them (EncryptionInfo, EncryptedPackage).
    $s = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 504);
    $name = static fn(string $n): string => str_pad(mb_convert_encoding($n, 'UTF-16LE', 'UTF-8'), 64, "\0");
    $s .= $name('Root Entry') . str_repeat("\0", 64) . $name('EncryptionInfo') . str_repeat("\0", 64) . $name('EncryptedPackage') . str_repeat("\0", 64);
    return $s . random_bytes(2048);
}

function hzo_old_doc(): string {
    return "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 504) . str_pad(mb_convert_encoding('WordDocument', 'UTF-16LE', 'UTF-8'), 64, "\0") . random_bytes(1024);
}

function hzo_resume_lines(string $name, string $email): array {
    return [
        $name, 'Email: ' . $email, 'Senior Java Developer',
        'Summary: Java developer with 6 years of experience building Spring Boot microservices, REST APIs and SQL databases.',
        'Skills: Java, Spring Boot, Spring MVC, Hibernate, JPA, SQL, MySQL, REST, Microservices, Maven, Git, JUnit.',
        'Experience: Java Developer at Example Systems (2019-2025): Spring Boot services, SQL tuning, REST APIs.',
        'Education: B.Tech Computer Science.',
    ];
}
