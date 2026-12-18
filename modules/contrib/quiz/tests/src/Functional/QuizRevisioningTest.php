<?php

namespace Drupal\Tests\quiz\Functional;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\quiz\Entity\QuizQuestion;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test quiz revisioning.
 */
#[Group('quiz')]
#[RunTestsInSeparateProcesses]
class QuizRevisioningTest extends QuizTestBase {

  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['quiz_truefalse'];

  /**
   * Test quiz revisioning.
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   * @throws \Behat\Mink\Exception\ResponseTextException
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   */
  public function testQuizRevisioning(): void {
    $config = \Drupal::configFactory()->getEditable('quiz.settings');
    $config->set('revisioning', TRUE)->save();

    $this->drupalLogin($this->admin);
    $question = $this->createQuestion([
      'title' => 'Revision 1',
      'body' => 'Revision 1',
      'type' => 'truefalse',
      'truefalse_correct' => 1,
      'feedback' => 'Question feedback for Revision 1',
    ]);
    $quiz_node = $this->linkQuestionToQuiz($question);
    $quiz_node->set('allow_resume', 1)->save();

    // Check for first revision.
    $this->drupalLogin($this->user);
    $this->drupalGet("quiz/{$quiz_node->id()}/take");
    $this->assertSession()->pageTextContains("Revision 1");

    // Attempt to update question. We have to create a new revision.
    $this->drupalLogin($this->admin);
    $this->drupalGet("quiz-question/{$question->id()}/edit");
    $this->assertSession()->pageTextContains('Warning: This question has attempts.');
    $this->submitForm([], (string) $this->t('Save'));
    $this->assertSession()->pageTextContains('Create new revision field is required.');
    $this->submitForm([
      'title[0][value]' => 'Revision 2',
      'body[0][value]' => 'Revision 2',
      'truefalse_correct' => '0',
      'feedback[0][value]' => 'Question feedback for Revision 2',
      'revision' => '1',
    ], (string) $this->t('Save'));
    // Reload the question to get current revision ID.
    \Drupal::entityTypeManager()->getStorage('quiz_question')->resetCache();
    $question = QuizQuestion::load($question->id());

    // As the quiz taker, finish out the attempt.
    $this->drupalLogin($this->user);
    $this->drupalGet("quiz/{$quiz_node->id()}/take");
    $this->assertSession()->pageTextContains("Revision 1");
    $this->submitForm([
      "question[{$question->id()}][answer]" => '1',
    ], (string) $this->t('Finish'));
    $this->assertSession()->pageTextContains('You got 1 of 1 possible points.');
    $this->assertSession()->pageTextContains('Question feedback for Revision 1');

    // Take quiz again. Should be on SAME revision of the question. We have not
    // yet updated the Quiz with the new revision of the Question.
    $this->drupalGet("quiz/{$quiz_node->id()}/take");
    $this->assertSession()->pageTextContains("Revision 1");

    // We have an updated question and one Quiz revision with an attempt. We
    // need to update the quiz to use the new question. But there are attempts
    // on the quiz. Update the quiz to use the latest revision.
    $this->drupalLogin($this->admin);
    $this->drupalGet("quiz/{$quiz_node->id()}/questions");
    $this->assertSession()->pageTextContains('This quiz has been answered.');
    $this->clickLink('create a new revision');
    $this->assertSession()->pageTextContains('Warning: This quiz has attempts.');
    $this->submitForm([
      'revision' => TRUE,
    ], (string) $this->t('Save'));
    $this->assertSession()->pageTextNotContains('This quiz has been answered.');
    $this->submitForm([
      "question_list[{$question->getRevisionId()}][question_vid]" => TRUE,
    ], (string) $this->t('Submit'));

    // Take quiz again. Should be on SAME revision. We have not yet finished
    // this attempt.
    $this->drupalLogin($this->user);
    $this->drupalGet("quiz/{$quiz_node->id()}/take");
    $this->assertSession()->pageTextContains("Revision 1");
    // Finish the attempt.
    $this->submitForm([
      "question[{$question->id()}][answer]" => '1',
    ], (string) $this->t('Finish'));
    $this->assertSession()->pageTextContains('You got 1 of 1 possible points.');
    $this->assertSession()->pageTextContains('Question feedback for Revision 1');

    // Take quiz again we should be on the new result, finally.
    $this->drupalGet("quiz/{$quiz_node->id()}/take");
    $this->assertSession()->pageTextContains("Revision 2");
    // Finish the attempt.
    $this->submitForm([
      "question[{$question->id()}][answer]" => '1',
    ], (string) $this->t('Finish'));
    $this->assertSession()->pageTextContains('You got 0 of 1 possible points.');
    $this->assertSession()->pageTextContains('Question feedback for Revision 2');

    // Check admin override.
    $mega_admin = $this->createUser([
      'administer quiz',
      'administer quiz_question',
      'override quiz revisioning',
    ]);

    $this->drupalLogin($mega_admin);
    $this->drupalGet("quiz/{$quiz_node->id()}/questions");
  }

  /**
   * Tests update to the latest preserves revision.
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   * @throws \Behat\Mink\Exception\ResponseTextException
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   */
  public function testUpdateToLatestPreservesRevision(): void {
    $this->drupalLogin($this->admin);

    $question = $this->createQuestion([
      'title' => 'Original revision',
      'body' => 'Original revision',
      'type' => 'truefalse',
      'truefalse_correct' => 1,
    ]);
    $quiz = $this->linkQuestionToQuiz($question);
    $original_vid = $question->getRevisionId();

    // Create a new question revision so the "Update to latest" checkbox
    // appears.
    $this->drupalGet("quiz-question/{$question->id()}/edit");
    $this->submitForm([
      'title[0][value]' => 'Updated revision',
      'body[0][value]' => 'Updated revision',
      'revision' => '1',
    ], 'Save');

    // Submit the manage-questions form WITHOUT ticking "Update to latest".
    $this->drupalGet("quiz/{$quiz->id()}/questions");
    $this->submitForm([], 'Submit');

    // The relationship must still reference the original revision id, not 0.
    \Drupal::entityTypeManager()->getStorage('quiz_question_relationship')->resetCache();
    $relationships = \Drupal::entityTypeManager()
      ->getStorage('quiz_question_relationship')
      ->loadByProperties(['quiz_id' => $quiz->id()]);
    $relationship = reset($relationships);
    $this->assertNotEquals(0, $relationship->get('question_vid')->getString());
    $this->assertEquals($original_vid, $relationship->get('question_vid')->getString());

    // Taking the quiz must not fatal.
    $this->drupalLogin($this->user);
    $this->drupalGet("quiz/{$quiz->id()}/take");
    $this->assertSession()->pageTextContains('Original revision');
    $this->submitForm([
      "question[{$question->id()}][answer]" => '1',
    ], 'Finish');
    $this->assertSession()->pageTextContains('You got 1 of 1 possible points.');
  }

  /**
   * Tests creating a new revision when a question was deleted outside the quiz.
   *
   * @throws \Behat\Mink\Exception\ExpectationException
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  public function testRevisionWithDeletedQuestion(): void {
    $config = \Drupal::configFactory()->getEditable('quiz.settings');
    $config->set('revisioning', TRUE)->save();

    $this->drupalLogin($this->admin);

    $question_keep = $this->createQuestion([
      'title' => 'Surviving question',
      'body' => 'Surviving question',
      'type' => 'truefalse',
      'truefalse_correct' => 1,
    ]);
    $question_delete = $this->createQuestion([
      'title' => 'Deleted question',
      'body' => 'Deleted question',
      'type' => 'truefalse',
      'truefalse_correct' => 0,
    ]);

    $quiz = $this->linkQuestionToQuiz($question_keep);
    $this->linkQuestionToQuiz($question_delete, $quiz);

    // Delete the question entity directly, bypassing the quiz Remove UI,
    // leaving an orphaned quiz_question_relationship record.
    $question_delete->delete();

    // Creating a new quiz revision must not fatal with the orphaned
    // relationship.
    $this->drupalGet("quiz/{$quiz->id()}/edit");
    $this->submitForm(['revision' => TRUE], (string) $this->t('Save'));
    $this->assertSession()->statusCodeEquals(200);

    // The surviving question must still be in the new revision only.
    $entity_type_manager = \Drupal::entityTypeManager();
    $entity_type_manager->getStorage('quiz');
    $quiz = $entity_type_manager->getStorage('quiz')->load($quiz->id());
    $entity_type_manager->getStorage('quiz_question_relationship');
    $relationships = $entity_type_manager
      ->getStorage('quiz_question_relationship')
      ->loadByProperties([
        'quiz_id' => $quiz->id(),
        'quiz_vid' => $quiz->getRevisionId(),
      ]);
    $this->assertCount(1, $relationships);
    $relationship = reset($relationships);
    $this->assertEquals($question_keep->id(), $relationship->get('question_id')->target_id);
  }

  /**
   * Test quiz with revisioning off.
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   * @throws \Behat\Mink\Exception\ResponseTextException
   */
  public function testQuizNoRevisioning(): void {
    $this->drupalLogin($this->admin);
    $question_node = $this->createQuestion([
      'title' => 'Revision 1',
      'body' => 'Revision 1',
      'type' => 'truefalse',
      'truefalse_correct' => 1,
      'feedback' => 'Question feedback for Revision 1',
    ]);
    $quiz_node = $this->linkQuestionToQuiz($question_node);

    $this->drupalGet("quiz/{$quiz_node->id()}/take");
    $this->assertSession()->pageTextContains("Revision 1");
    // Finish the attempt.
    $this->submitForm([
      "question[{$question_node->id()}][answer]" => '1',
    ], (string) $this->t('Finish'));

    // Check blocked access to update quiz and question.
    $this->drupalGet("quiz/{$quiz_node->id()}/edit");
    $this->assertSession()->pageTextContains('You must delete all attempts on this quiz before editing.');
    $this->assertSession()
      ->elementAttributeExists('css', '#edit-submit', 'disabled');

    $this->drupalGet("quiz-question/{$question_node->id()}/edit");
    $this->assertSession()->pageTextContains('You must delete all attempts on this question before editing.');
    $this->assertSession()
      ->elementAttributeExists('css', '#edit-submit', 'disabled');

    // Check admin override.
    $mega_admin = $this->createUser([
      'administer quiz',
      'administer quiz_question',
      'override quiz revisioning',
    ]);

    $this->drupalLogin($mega_admin);

    $this->drupalGet("quiz/{$quiz_node->id()}/edit");
    $this->assertSession()->pageTextContains('You should delete all attempts on this quiz before editing.');
    $this->submitForm([], (string) $this->t('Save'));

    $this->drupalGet("quiz-question/{$question_node->id()}/edit");
    $this->assertSession()->pageTextContains('You should delete all attempts on this question before editing.');
    $this->submitForm([], (string) $this->t('Save'));
  }

}
