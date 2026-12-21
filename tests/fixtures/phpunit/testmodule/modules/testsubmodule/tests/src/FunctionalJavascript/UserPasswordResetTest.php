<?php

namespace Drupal\Tests\testsubmodule\FunctionalJavascript;

use Drupal\Core\Database\Database;
use Drupal\Core\Test\AssertMailTrait;
use Drupal\Core\Url;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\Tests\TestFileCreationTrait;
use Drupal\user\Entity\User;

/**
 * Ensure that password reset methods work as expected.
 *
 * @group user
 */
class UserPasswordResetTest extends WebDriverTestBase {

    use AssertMailTrait {
        getMails as drupalGetMails;
    }

    use TestFileCreationTrait {
        getTestFiles as drupalGetTestFiles;
    }

    /**
     * The profile to install as a basis for testing.
     *
     * This test uses the standard profile to test the password reset in
     * combination with an ajax request provided by the user picture configuration
     * in the standard profile.
     *
     * @var string
     */
    protected $profile = 'standard';

    /**
     * The user object to test password resetting.
     *
     * @var \Drupal\user\UserInterface
     */
    protected $account;

    /**
     * {@inheritdoc}
     */
    protected static $modules = ['block'];

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void {
        // Drupal 10's WebDriver client does not work with Selenium 4: in W3C
        // mode chromedriver rejects its clicks (HTTP 400), and Selenium 4 does
        // not accept its legacy (non-W3C) sessions. Drupal 10 is end of life in
        // December 2026, so these tests only run on Drupal 11 and later.
        if (version_compare(\Drupal::VERSION, '11.0', '<')) {
            $this->markTestSkipped('Drupal 10 WebDriver tests do not work with Selenium 4.');
        }
        parent::setUp();

        // Create a user.
        $account = $this->drupalCreateUser();

        // Activate user by logging in.
        $this->drupalLogin($account);

        $this->account = User::load($account->id());
        $this->account->pass_raw = $account->pass_raw;
        $this->drupalLogout();

        // Set the last login time that is used to generate the one-time link so
        // that it is definitely over a second ago.
        $account->login = \Drupal::time()->getRequestTime() - mt_rand(10, 100000);
        Database::getConnection()->update('users_field_data')
            ->fields(['login' => $account->getLastLoginTime()])
            ->condition('uid', $account->id())
            ->execute();
    }

    /**
     * Tests password reset functionality with an AJAX form.
     *
     * Make sure the ajax request from uploading a user picture does not
     * invalidate the reset token.
     */
    public function testUserPasswordResetWithAdditionalAjaxForm() {
        $this->drupalGet(Url::fromRoute('user.reset.form', ['uid' => $this->account->id()]));

        // Try to reset the password for an invalid account.
        $this->drupalGet('user/password');

        // Reset the password by username via the password reset page.
        $edit['name'] = $this->account->getAccountName();
        $this->submitForm($edit, 'Submit');

        $resetURL = $this->getResetURL();
        $this->drupalGet($resetURL);

        // Login
        $this->submitForm([], 'Log in');

        // Generate file.
        $image_file = current($this->drupalGetTestFiles('image'));
        $image_path = \Drupal::service('file_system')->realpath($image_file->uri);

        // Upload file.
        $this->getSession()->getPage()->attachFileToField('files[user_picture_0]', $image_path);
        $this->assertSession()->waitForButton('Remove');

        // Change the forgotten password.
        $password = \Drupal::service('password_generator')->generate();
        $edit = ['pass[pass1]' => $password, 'pass[pass2]' => $password];
        $this->submitForm($edit, 'Save');

        // Verify that the password reset session has been destroyed.
        $this->submitForm($edit, 'Save');
        // Password needed to make profile changes.
        $this->assertSession()->pageTextContains("Your current password is missing or incorrect; it's required to change the Password.");
    }

    /**
     * Retrieves password reset email and extracts the login link.
     */
    public function getResetURL() {
        // Assume the most recent email.
        $_emails = $this->drupalGetMails();
        $email = end($_emails);
        $urls = [];
        preg_match('#.+user/reset/.+#', $email['body'], $urls);

        return $urls[0];
    }

}
