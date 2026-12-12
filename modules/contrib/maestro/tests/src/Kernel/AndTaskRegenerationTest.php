<?php

declare(strict_types=1);

namespace Drupal\Tests\maestro\Kernel;

use Drupal;
use Drupal\KernelTests\KernelTestBase;
use Drupal\maestro\Engine\MaestroEngine;
use Drupal\maestro\Entity\MaestroQueue;
use const TASK_STATUS_FALSE_BRANCH;
use const TASK_STATUS_SUCCESS;

/**
 * And Task regeneration test.
 *
 * @group maestro
 */
final class AndTaskRegenerationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'maestro',
    'maestro_test_maestro_templates',
    'maestro_utilities',
  ];

  protected MaestroEngine $maestroEngine;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('maestro_template');
    $this->installEntitySchema('maestro_queue');
    $this->installEntitySchema('maestro_process');
    $this->installEntitySchema('maestro_entity_identifiers');
    $this->installEntitySchema('maestro_process_variables');
    $this->installEntitySchema('maestro_process_status');
    $this->installEntitySchema('maestro_production_assignments');

    $this->installConfig([
      'maestro_test_maestro_templates',
    ]);

    $this->maestroEngine = new MaestroEngine();
  }

  /**
   * This tests a template which ideally work.
   * For the template to work Maestro needs to persist transitions.
   */
  public function testAndTaskAfterLoop(): void {
    $process_id = $this->maestroEngine->newProcess("andtask_after_loop");
    $process = MaestroEngine::getProcessEntryById($process_id);

    /** @var MaestroQueue[] $allTasks */
    $allTasks = MaestroQueue::loadMultiple();
    self::assertCount(1, $allTasks);
    self::assertEquals('start', $allTasks[1]->task_id->value);
    self::assertEquals('MaestroStart', $allTasks[1]->task_class_name->value);


    $this->maestroEngine->cleanQueue();
    $allTasks = MaestroQueue::loadMultiple();
    self::assertCount(3, $allTasks);
    self::assertEquals('wait', $allTasks[2]->task_id->value);
    self::assertEquals('MaestroAnd', $allTasks[2]->task_class_name->value);
    self::assertEquals(TASK_STATUS_ACTIVE, $allTasks[2]->status->value);
    self::assertEquals('task1', $allTasks[3]->task_id->value);
    self::assertEquals('MaestroBatchFunction', $allTasks[3]->task_class_name->value);

    $this->maestroEngine->cleanQueue();
    $allTasks = MaestroQueue::loadMultiple();
    self::assertCount(4, $allTasks);
    self::assertEquals(TASK_STATUS_ACTIVE, $allTasks[2]->status->value);
    self::assertEquals('counter', $allTasks[4]->task_id->value);
    self::assertEquals('MaestroSetProcessVariable', $allTasks[4]->task_class_name->value);

    $this->maestroEngine->cleanQueue();
    $allTasks = MaestroQueue::loadMultiple();
    self::assertCount(5, $allTasks);
    self::assertEquals(TASK_STATUS_ACTIVE, $allTasks[2]->status->value);
    self::assertEquals('loop', $allTasks[5]->task_id->value);
    self::assertEquals('MaestroIf', $allTasks[5]->task_class_name->value);

    $this->maestroEngine->cleanQueue();
    $allTasks = MaestroQueue::loadMultiple();
    self::assertCount(6, $allTasks);
    self::assertEquals(TASK_STATUS_ACTIVE, $allTasks[2]->status->value);
    self::assertEquals('task1', $allTasks[6]->task_id->value);
    self::assertEquals('MaestroBatchFunction', $allTasks[6]->task_class_name->value);

    $this->maestroEngine->cleanQueue();
    $allTasks = MaestroQueue::loadMultiple();
    self::assertEquals(TASK_STATUS_ACTIVE, $allTasks[2]->status->value);
    self::assertCount(7, $allTasks);
    self::assertEquals('counter', $allTasks[7]->task_id->value);
    self::assertEquals('MaestroSetProcessVariable', $allTasks[7]->task_class_name->value);

    $this->maestroEngine->cleanQueue();
    $allTasks = MaestroQueue::loadMultiple();
    self::assertCount(8, $allTasks);
    self::assertEquals(TASK_STATUS_ACTIVE, $allTasks[2]->status->value);
    self::assertEquals('loop', $allTasks[8]->task_id->value);
    self::assertEquals('MaestroIf', $allTasks[8]->task_class_name->value);

    $this->maestroEngine->cleanQueue();
    self::assertEquals(TASK_STATUS_FALSE_BRANCH, $allTasks[8]->status->value);

    $this->maestroEngine->cleanQueue();
    $allTasks = MaestroQueue::loadMultiple();
    self::assertCount(9, $allTasks);
    self::assertEquals(TASK_STATUS_SUCCESS, $allTasks[2]->status->value);
    self::assertEquals('end', $allTasks[9]->task_id->value);
    self::assertEquals('MaestroEnd', $allTasks[9]->task_class_name->value);

    $this->maestroEngine->cleanQueue();
    self::assertTrue((bool) $process->complete->value);
  }

  /**
   * An AND that has already fired is created and fires again after a loop.
   *
   * The andtask_loop_back template splits into two branches joined by an
   * AND, then loops back above the split once. The loop back regenerates the
   * first pass, and on the second pass the AND has to be created anew and
   * count only the second pass's branches, or the process never reaches its
   * end.
   */
  public function testAndTaskReArmsAfterLoopBack(): void {
    $process_id = $this->maestroEngine->newProcess('andtask_loop_back');

    // Run the orchestrator until the process completes; the template needs
    // well under this many passes.
    for ($pass = 0; $pass < 30; $pass++) {
      $this->maestroEngine->cleanQueue();
      if (MaestroEngine::getProcessEntryById($process_id)->complete->value) {
        break;
      }
    }

    self::assertEquals('2', MaestroEngine::getProcessVariable('loop-count', $process_id), 'The flow looped back once.');

    $joins = array_filter(MaestroQueue::loadMultiple(), fn(MaestroQueue $task) => $task->task_id->value === 'join');
    self::assertCount(2, $joins, 'The AND was created on each pass.');
    foreach ($joins as $join) {
      self::assertEquals(TASK_STATUS_SUCCESS, $join->status->value, 'The AND fired on each pass.');
    }

    self::assertTrue((bool) MaestroEngine::getProcessEntryById($process_id)->complete->value, 'The process reached its end.');
  }

}
