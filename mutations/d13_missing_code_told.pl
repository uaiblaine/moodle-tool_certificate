s/\$issue = \$DB->get_record\('tool_certificate_issues', \['code' => \$code\]\);/\$issue = \$DB->get_record('tool_certificate_issues', ['code' => \$code], '*', MUST_EXIST);/;
