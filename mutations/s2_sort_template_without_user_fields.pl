s/(function get_issues_for_template\(.*?)self::validate_sort\(\(string\) \$sort, self::sort_user_fields\(\$context\)\)/$1self::validate_sort((string) \$sort, [])/s;
