@tool @tool_certificate @certificateelement_paragraph @javascript
Feature: Paragraph element with variables
  In order to print a formatted text with the learner's values on a certificate
  As an admin
  I need to add a paragraph and insert variables into its text

  Background:
    Given the following certificate templates exist:
      | name          | numberofpages |
      | Certificate 1 | 1             |
    And I log in as "admin"
    And I navigate to "Certificates > Manage certificate templates" in site administration
    And I follow "Certificate 1"

  Scenario: Add a paragraph, insert a variable and edit it again
    When I add the element "Paragraph" to page "1" of the "Certificate 1" site certificate template
    And I set the field "Text" to "The school certifies that <b>"
    And I set the field "Insert a variable" to "Full name"
    And I set the following fields to these values:
      | Line alignment     | Centre |
      | Vertical alignment | Middle |
    And I click on "Save" "button" in the ".modal.show .modal-footer" "css_element"
    Then I should see "Paragraph" in the "[data-region='elementlist']" "css_element"
    And I click on "Edit 'Paragraph'" "link" in the "Paragraph" "list_item"
    And the following fields match these values:
      | Text               | The school certifies that <b>{{user:fullname}} |
      | Line alignment     | Centre                                         |
      | Vertical alignment | Middle                                         |
      | Height             | 40                                             |

  Scenario: An unknown variable is refused, and variables can still be inserted after the refusal
    When I add the element "Paragraph" to page "1" of the "Certificate 1" site certificate template
    And I set the field "Text" to "Certified: {{user:nosuchfield}}"
    And I click on "Save" "button" in the ".modal.show .modal-footer" "css_element"
    Then I should see "These are not variables of this site" in the ".modal.show" "css_element"
    And I set the field "Text" to "Certified:"
    And I set the field "Insert a variable" to "Full name"
    And I click on "Save" "button" in the ".modal.show .modal-footer" "css_element"
    And I should see "Paragraph" in the "[data-region='elementlist']" "css_element"
    And I click on "Edit 'Paragraph'" "link" in the "Paragraph" "list_item"
    And the following fields match these values:
      | Text | Certified:{{user:fullname}} |
