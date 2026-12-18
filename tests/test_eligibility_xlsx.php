<?php
declare(strict_types=1);
require dirname(__DIR__).'/public/index.php';
use App\Services\{XlsxReader,XlsxWriter};
$pass=0;
function xlsxCheck(string $name,bool $ok):void {global $pass;if(!$ok)throw new RuntimeException('FAIL '.$name);$pass++;echo 'PASS '.$name."\n";}
function deniesXlsx(callable $fn):bool {try{$fn();return false;}catch(InvalidArgumentException){return true;}}
$path=tempnam(sys_get_temp_dir(),'eligibility_xlsx_');
try{
    $w=new XlsxWriter();$w->addSheet('Danh sách',[['cells'=>['Mã sinh viên','Họ tên']],['cells'=>['SV001','Nguyễn Đức Ánh']],['cells'=>['00123','=Không phải công thức']]]);$w->save($path);
    $rows=XlsxReader::rows($path);
    xlsxCheck('Writer/reader roundtrip preserves Vietnamese and leading zeros',$rows[1][1]==='Nguyễn Đức Ánh'&&$rows[2][0]==='00123');
    xlsxCheck('Writer formula-like text remains plain data',$rows[2][1]==='=Không phải công thức');
    $zip=new ZipArchive();$zip->open($path);$original=$zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->addFromString('xl/sharedStrings.xml','<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Mã sinh viên</t></si><si><r><t>SV</t></r><r><t>0001</t></r></si></sst>');
    $sheet='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="C1" t="s"><v>0</v></c></row><row r="3"><c r="C3" t="s"><v>1</v></c></row></sheetData></worksheet>';
    $zip->addFromString('xl/worksheets/sheet1.xml',$sheet);$zip->close();
    $rows=XlsxReader::rows($path);xlsxCheck('Native Excel sharedStrings, rich text and sparse columns',$rows[0][2]==='Mã sinh viên'&&$rows[1][2]==='SV0001');
    foreach([
        'cached formula'=>str_replace('<v>1</v>','<f>SUM(1,1)</f><v>1</v>',$sheet),
        'invalid shared index'=>str_replace('<v>1</v>','<v>999</v>',$sheet),
        'DTD entity'=>'<!DOCTYPE worksheet [<!ENTITY x SYSTEM "file:///private">]>'.$sheet,
        'oversized column'=>str_replace('C3','ZZZ3',$sheet),
        'invalid XML'=>'not xml',
    ] as $label=>$xml){$zip->open($path);$zip->addFromString('xl/worksheets/sheet1.xml',$xml);$zip->close();xlsxCheck('Reject '.$label,deniesXlsx(fn()=>XlsxReader::rows($path)));}
    $zip->open($path);$zip->addFromString('xl/worksheets/sheet1.xml',$original);$zip->addFromString('xl/vbaProject.bin','macro');$zip->close();
    xlsxCheck('Reject embedded macros',deniesXlsx(fn()=>XlsxReader::rows($path)));
}finally{@unlink($path);}
echo "$pass PASS, 0 FAIL\n";
