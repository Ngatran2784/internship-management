<?php
declare(strict_types=1);
/** Sync only explicitly planned columns of rows already present in the fabricated seed.
 * php sync_seed_columns.php <plan.json>; never export a primary database wholesale.
 */
if(PHP_SAPI!=='cli'||empty($argv[1]))exit(1);
$plan=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);$updates=$plan['updates'];
$pdo=new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
function splitSeedValues(string $sql):array{
    $parts=[];$start=0;$depth=0;$quote=false;
    for($i=0,$n=strlen($sql);$i<$n;$i++){
        $c=$sql[$i];if($quote){if($c==='\\')$i++;elseif($c==="'")$quote=false;continue;}
        if($c==="'")$quote=true;elseif($c==='(')$depth++;elseif($c===')')$depth--;elseif($c===','&&$depth===0){$parts[]=substr($sql,$start,$i-$start);$start=$i+1;}
    }$parts[]=substr($sql,$start);return $parts;
}
$file=dirname(__DIR__,3).'/database/02_seed_data.sql';$lines=explode("\n",file_get_contents($file));$seen=[];
foreach($lines as &$line){$line=rtrim($line,"\r");if(!preg_match('/^INSERT INTO `([^`]+)` \((.*?)\) VALUES \((.*)\);$/',$line,$m))continue;
    preg_match_all('/`([^`]+)`/',$m[2],$cols);$columns=$cols[1];$values=splitSeedValues($m[3]);
    if(count($columns)!==count($values))throw new RuntimeException('Invalid seed INSERT');
    foreach($updates as $index=>$u){if($u['table']!==$m[1])continue;$matches=true;
        foreach($u['key'] as $key=>$value){$pos=array_search($key,$columns,true);$literal=is_int($value)?(string)$value:$pdo->quote($value);if($pos===false||trim($values[$pos])!==$literal){$matches=false;break;}}
        if(!$matches)continue;if(isset($seen[$index]))throw new RuntimeException('Duplicate seed key');$seen[$index]=true;
        foreach($u['values'] as $key=>$value){$pos=array_search($key,$columns,true);if($pos===false)throw new RuntimeException('Column missing in seed');$values[$pos]=$value===null?'NULL':(is_int($value)?(string)$value:$pdo->quote($value));}
    }
    $line='INSERT INTO `'.$m[1].'` ('.$m[2].') VALUES ('.implode(',',$values).');';
}unset($line);
if(count($seen)!==count($updates)){
    $missing=[];foreach($updates as $index=>$u)if(!isset($seen[$index]))$missing[]=['table'=>$u['table'],'key'=>$u['key']];
    throw new RuntimeException('Some planned rows are not in the fabricated seed; abort: '.json_encode($missing));
}
file_put_contents($file,implode("\n",$lines));echo count($seen)." planned seed rows synchronized\n";
