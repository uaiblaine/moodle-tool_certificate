s/(function get_issues_for_template\(.*?)\$sort = self::validate_sort\(\(string\) \$sort, self::sort_user_fields\(\$context\)\);/$1\$sort = (string) \$sort ?: 'ci.timecreated DESC';/s;
