@mod @mod_booking @bookingextension @bookingextension_parentmanager
Feature: Parents book, move and cancel slots for their children
  The users, links, options and the purchase of the second scenario are made with the generators
  and the booking and cart APIs; the scenarios only do in the browser what a user does there.

  Background:
    Given the following "custom profile fields" exist:
      | datatype | shortname | name    | visible |
      | text     | credit    | Credits | 2       |
    And the following "users" exist:
      | username | firstname | lastname | email                | profile_field_credit |
      | claire   | Claire    | Martin   | claire@example.com   | 10                   |
      | lea      | Lea       | Martin   | lea@example.com      | 0                    |
      | hugo     | Hugo      | Martin   | hugo@example.com     | 0                    |
      | max      | Max       | Other    | max@example.com      | 0                    |
      | tom      | Tom       | Weber    | tom@example.com      | 10                   |
    And the role "parent" links parents to their children for booking
    And the following "role assigns" exist:
      | user   | role   | contextlevel | reference |
      | claire | parent | User         | lea       |
      | claire | parent | User         | hugo      |
    And the following config values are set as admin:
      | config                      | value  | plugin |
      | bookwithcreditsactive       | 1      | booking |
      | bookwithcreditsprofilefield | credit | booking |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user   | course | role    |
      | claire | C1     | student |
      | lea    | C1     | student |
      | hugo   | C1     | student |
      | max    | C1     | student |
      | tom    | C1     | student |
    And I clean booking cache
    And I change viewport size to "1366x4000"

  @javascript
  Scenario: Parentmanager: a parent books two children with credits, frees and moves a slot, the children cannot, the parent cancels
    Given the following "activities" exist:
      | activity | course | name     | intro         | eventtype | Default view for booking options | cancancelbook |
      | booking  | C1     | Homework | Homework help | Webinar   | All bookings                     | 1             |
    And the following "mod_booking > options" exist:
      | booking  | text          | course | description   | optiontype | credits | slot_enabled | slot_type | slot_booking_view_mode | slot_duration_minutes | slot_opening_time | slot_closing_time | slot_valid_from | slot_valid_until | slot_day_1 | slot_day_2 | slot_day_3 | slot_day_4 | slot_day_5 | slot_day_6 | slot_day_7 | slot_max_participants_per_slot | slot_max_slots_per_user | slot_allow_self_rebooking | slot_booking_notice_minutes | bo_cond_customform_restrict | bo_cond_customform_select_1_1 | bo_cond_customform_label_1_1 | bo_cond_customform_value_1_1 |
      | Homework | Homework help | C1     | Two credits   | 2          | 2       | 1            | fixed     | list                   | 60                    | 09:00             | 12:00             | ## today ##     | ## +7 days ##    | 1          | 1          | 1          | 1          | 1          | 1          | 1          | 3                              | 2                       | 1                         | 1440                        | 1                           | parentmanagerchildren         | Who is this booking for?     |                              |
    # Without linked children there is nobody to choose.
    When I am on the "Homework" Activity page logged in as tom
    And I click on "2 credits per slot" "text" in the ".allbookingoptionstable_r1" "css_element"
    Then I should see "No users are linked to you." in the ".modal-dialog" "css_element"
    And I log out
    # The parent is offered her own children only.
    When I am on the "Homework" Activity page logged in as claire
    And I click on "2 credits per slot" "text" in the ".allbookingoptionstable_r1" "css_element"
    And I open the autocomplete suggestions list in the ".modal-dialog" "css_element"
    Then I should see "Lea Martin" in the ".form-autocomplete-suggestions" "css_element"
    And I should see "Hugo Martin" in the ".form-autocomplete-suggestions" "css_element"
    And I should not see "Max Other" in the ".form-autocomplete-suggestions" "css_element"
    And I click on "Lea Martin" item in the autocomplete list
    And I open the autocomplete suggestions list in the ".modal-dialog" "css_element"
    And I click on "Hugo Martin" item in the autocomplete list
    And I follow "Continue"
    And I wait until the page is ready
    # The minimum notice of 24 hours keeps today out of the slot list.
    Then I should see "## +3 days ##%A, %d %B %Y##" in the ".booking-slot-list" "css_element"
    And I should not see "## today ##%A, %d %B %Y##" in the ".booking-slot-list" "css_element"
    And I select the slot at "09:00" in 3 days
    And I select the slot at "10:00" in 3 days
    And I follow "Continue"
    Then I should see "Thank you! You have successfully booked" in the ".modal-dialog" "css_element"
    # 2 slots x 2 children x 2 credits.
    When I visit "/user/profile.php"
    Then I should see "2" in the "//dt[normalize-space(.)='Credits']/following-sibling::dd[1]" "xpath_element"
    # Freeing one slot gives back its credits for both children.
    When I am on the "Homework" Activity page
    And I click on ".booking-slot-release" "css_element" in the ".allbookingoptionstable_r1" "css_element"
    And I click on "Cancel slot" "button" in the ".modal.show .modal-footer" "css_element"
    And I wait until the page is ready
    And I visit "/user/profile.php"
    Then I should see "6" in the "//dt[normalize-space(.)='Credits']/following-sibling::dd[1]" "xpath_element"
    # Moving the remaining slot moves both children.
    When I am on the "Homework" Activity page
    And I click on "Move or cancel slot" "text" in the ".allbookingoptionstable_r1" "css_element"
    And I choose the slot at "11:00" in 4 days to move to
    And I click on "Update my booking" "button" in the ".modal.show" "css_element"
    And I click on "Confirm update" "button"
    Then I should see "Your slot has been moved"
    And I log out
    # A child sees the moved booking but can neither free, move nor cancel it.
    When I am on the "Homework" Activity page logged in as lea
    Then I should see "This booking was made for you." in the ".allbookingoptionstable_r1" "css_element"
    And I should see the time of the slot at "11:00" in 4 days in ".allbookingoptionstable_r1"
    And ".booking-slot-release" "css_element" should not exist in the ".allbookingoptionstable_r1" "css_element"
    And I should not see "Undo my booking" in the ".allbookingoptionstable_r1" "css_element"
    And I should not see "Move or cancel slot" in the ".allbookingoptionstable_r1" "css_element"
    And I log out
    # The parent cancels: both children are cancelled and all credits come back.
    When I am on the "Homework" Activity page logged in as claire
    And I click on "Undo my booking" "text" in the ".allbookingoptionstable_r1" "css_element"
    And I click on "Click again to confirm cancellation" "text" in the ".allbookingoptionstable_r1" "css_element"
    And I wait until the page is ready
    And I visit "/user/profile.php"
    Then I should see "10" in the "//dt[normalize-space(.)='Credits']/following-sibling::dd[1]" "xpath_element"
    And I log out
    When I am on the "Homework" Activity page logged in as hugo
    Then I should not see "This booking was made for you." in the ".allbookingoptionstable_r1" "css_element"

  @javascript
  Scenario: Parentmanager: a parent cancels the purchase of a paid slot for two children and gets the full price back
    Given the following "mod_booking > pricecategories" exist:
      | ordernum | identifier | name  | defaultvalue | disabled | pricecatsortorder |
      | 1        | default    | Price | 25           | 0        | 1                 |
    And the following "core_payment > payment accounts" exist:
      | name     |
      | Account1 |
    And the following "local_shopping_cart > payment gateways" exist:
      | account  | gateway | enabled | config                                                                                |
      | Account1 | paypal  | 1       | {"brandname":"Test paypal","clientid":"Test","secret":"Test","environment":"sandbox"} |
    And the following "local_shopping_cart > plugin setup" exist:
      | account  | cancelationfee |
      | Account1 | 0              |
    And the following "activities" exist:
      | activity | course | name     | intro          | eventtype | Default view for booking options | cancancelbook |
      | booking  | C1     | Tutoring | Maths tutoring | Webinar   | All bookings                     | 1             |
    And the following "mod_booking > options" exist:
      | booking  | text           | course | description | optiontype | useprice | slot_enabled | slot_type | slot_booking_view_mode | slot_duration_minutes | slot_opening_time | slot_closing_time | slot_valid_from | slot_valid_until | slot_day_1 | slot_day_2 | slot_day_3 | slot_day_4 | slot_day_5 | slot_day_6 | slot_day_7 | slot_max_participants_per_slot | slot_max_slots_per_user | slot_allow_self_rebooking | bo_cond_customform_restrict | bo_cond_customform_select_1_1 | bo_cond_customform_label_1_1 | bo_cond_customform_value_1_1 |
      | Tutoring | Maths tutoring | C1     | Paid slot   | 2          | 1        | 1            | fixed     | list                   | 60                    | 09:00             | 12:00             | ## tomorrow ##  | ## +7 days ##    | 1          | 1          | 1          | 1          | 1          | 1          | 1          | 3                              | 1                       | 1                         | 1                           | parentmanagerchildren         | Who is this booking for?     |                              |
    And "claire" has bought "Maths tutoring" for "lea, hugo" at "09:00" in 2 days with 200 EUR credit
    # The child sees the booking made for her, without a way to cancel it.
    When I am on the "Tutoring" Activity page logged in as lea
    Then I should see "This booking was made for you." in the ".allbookingoptionstable_r1" "css_element"
    And I should not see "Cancel purchase" in the ".allbookingoptionstable_r1" "css_element"
    And I log out
    # The parent cancels the purchase: the price of both places comes back as credit.
    When I am on the "Tutoring" Activity page logged in as claire
    And I click on "Cancel purchase" "text" in the ".allbookingoptionstable_r1" "css_element"
    Then I should see "50.00 EUR" in the ".modal.show" "css_element"
    And I click on "Cancel purchase" "button" in the ".modal.show .modal-footer" "css_element"
    And I wait until the page is ready
    And I visit "/local/shopping_cart/checkout.php"
    Then I should see "Remaining credit: 200.00 EUR"
    And I log out
    When I am on the "Tutoring" Activity page logged in as hugo
    Then I should not see "This booking was made for you." in the ".allbookingoptionstable_r1" "css_element"
