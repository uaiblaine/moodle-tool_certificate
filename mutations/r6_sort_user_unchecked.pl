s/(function get_issues_for_user\(.*?)\$sort = self::validate_sort\(\(string\) \$sort\);/$1\$sort = (string) \$sort ?: 'ci.timecreated DESC';/s;
