s/(        \/\/ Revoke certificate issues\.\n        \$this->revoke_issues\(\);\n)\n(        foreach \(\$this->get_pages\(\) as \$page\) \{\n            \$page->delete\(\);\n        \}\n)/$2\n$1/;
