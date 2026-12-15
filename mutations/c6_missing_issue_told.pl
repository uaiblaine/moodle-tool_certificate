s/if \(!\$issue\) \{\n(\s+)throw self::issue_not_allowed\(\);/if (!\$issue) {\n$1throw new \\moodle_exception('invalidrecord', 'error');/;
