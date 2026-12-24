s/if \(!\$lock\) \{\s+return;\s+\}//; s/\$lock->release\(\);/\$lock \&\& \$lock->release();/;
