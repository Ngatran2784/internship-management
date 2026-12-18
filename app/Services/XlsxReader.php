<?php
declare(strict_types=1);
namespace App\Services;

use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use ZipArchive;

/** Bounded, non-executing reader of the first XLSX worksheet; no macros/formulas/external fetches. */
final class XlsxReader
{
    private static function xml(string $text): DOMXPath
    {
        if(strlen($text)>10000000||preg_match('/<!DOCTYPE|<!ENTITY/i',$text))throw new InvalidArgumentException('XML Excel không an toàn hoặc quá lớn.');
        $old=libxml_use_internal_errors(true);
        try{$d=new DOMDocument();if(!$d->loadXML($text,LIBXML_NONET))throw new InvalidArgumentException('Nội dung Excel không hợp lệ.');return new DOMXPath($d);}
        finally{libxml_clear_errors();libxml_use_internal_errors($old);}
    }

    public static function rows(string $path): array
    {
        $z=new ZipArchive();if($z->open($path)!==true)throw new InvalidArgumentException('Chỉ hỗ trợ tệp Excel .xlsx hợp lệ.');
        try{
            if($z->numFiles>250)throw new InvalidArgumentException('Tệp Excel có quá nhiều thành phần.');
            $size=0;for($i=0;$i<$z->numFiles;$i++){$s=$z->statIndex($i);$size+=$s['size'];if($size>25000000||str_contains(strtolower($s['name']),'vbaproject'))throw new InvalidArgumentException('Tệp Excel quá lớn hoặc chứa macro.');}
            $work=self::xml($z->getFromName('xl/workbook.xml')?:'');
            $first=$work->query('//*[local-name()="sheet"]')->item(0);
            if(!$first)throw new InvalidArgumentException('Excel không có trang tính.');
            $rid=$first->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id');
            $rels=self::xml($z->getFromName('xl/_rels/workbook.xml.rels')?:'');$target=null;
            foreach($rels->query('//*[local-name()="Relationship"]') as $r)if($r->getAttribute('Id')===$rid&&$r->getAttribute('TargetMode')!=='External')$target=$r->getAttribute('Target');
            if(!$target||str_contains($target,'..'))throw new InvalidArgumentException('Liên kết trang tính Excel không hợp lệ.');
            $entry=str_starts_with($target,'/')?ltrim($target,'/'):'xl/'.$target;
            if(!preg_match('~^xl/worksheets/[^/]+\.xml$~D',$entry))throw new InvalidArgumentException('Không tìm thấy trang tính Excel.');
            $shared=[];$strings=$z->getFromName('xl/sharedStrings.xml');
            if($strings!==false){$x=self::xml($strings);foreach($x->query('//*[local-name()="si"]') as $si){$value='';foreach($x->query('.//*[local-name()="t"]',$si) as $t)$value.=$t->textContent;$shared[]=$value;}}
            $x=self::xml($z->getFromName($entry)?:'');$rows=[];
            foreach($x->query('//*[local-name()="sheetData"]/*[local-name()="row"]') as $row){
                if(count($rows)>=2001)throw new InvalidArgumentException('Excel chỉ được có tối đa 2000 sinh viên.');
                $cells=[];$next=0;
                foreach($x->query('./*[local-name()="c"]',$row) as $c){
                    if($x->query('./*[local-name()="f"]',$c)->length)throw new InvalidArgumentException('Excel không được chứa công thức; hãy dán giá trị mã sinh viên.');
                    $ref=$c->getAttribute('r');$col=$next;
                    if(preg_match('/^([A-Z]+)[1-9][0-9]*$/D',$ref,$m)){$col=0;foreach(str_split($m[1]) as $letter)$col=$col*26+ord($letter)-64;$col--;}
                    if($col>49)throw new InvalidArgumentException('Excel có quá nhiều cột.');$next=$col+1;
                    $v=$x->query('./*[local-name()="v"]',$c)->item(0)?->textContent??'';
                    if($c->getAttribute('t')==='s'){if(!ctype_digit($v)||!array_key_exists((int)$v,$shared))throw new InvalidArgumentException('Chuỗi Excel không hợp lệ.');$v=$shared[(int)$v];}
                    elseif($c->getAttribute('t')==='inlineStr'){$v='';foreach($x->query('.//*[local-name()="t"]',$c) as $t)$v.=$t->textContent;}
                    if(mb_strlen($v)>1000)throw new InvalidArgumentException('Ô Excel quá dài.');$cells[$col]=trim($v);
                }
                if(array_filter($cells,static fn($v)=>$v!==''))$rows[]=$cells;
            }
            return $rows;
        }finally{$z->close();}
    }
}
