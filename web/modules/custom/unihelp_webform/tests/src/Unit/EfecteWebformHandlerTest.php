<?php

namespace Drupal\Tests\unihelp_webform\Unit;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\unihelp_webform\Plugin\WebformHandler\EfecteWebformHandler;
use Drupal\webform\WebformSubmissionInterface;
use Drupal\webform\WebformInterface;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Unit tests for EfecteWebformHandler.
 *
 * @coversDefaultClass \Drupal\unihelp_webform\Plugin\WebformHandler\EfecteWebformHandler
 * @group unihelp_webform
 */
class EfecteWebformHandlerTest extends UnitTestCase {

  /**
   * The webform handler under test.
   */
  protected EfecteWebformHandler $handler;

  /**
   * Mock webform submission.
   */
  protected WebformSubmissionInterface|MockObject $submission;

  /**
   * Mock webform.
   */
  protected WebformInterface|MockObject $webform;

  /**
   * Mock string translation service.
   */
  protected TranslationInterface|MockObject $stringTranslation;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->submission = $this->createMock(WebformSubmissionInterface::class);
    $this->webform = $this->createMock(WebformInterface::class);
    $this->submission->method('getWebform')->willReturn($this->webform);

    // Mock the string translation service.
    $this->stringTranslation = $this->createMock(TranslationInterface::class);
    $this->stringTranslation->method('translate')
      ->willReturnCallback(function ($string, array $args = []) {
        return $string;
      });

    // Create handler with minimal dependencies for unit testing.
    $configuration = [
      'field_mappings' => [
        [
          'fields' => [
            'supportGroup' => 'SG-STUDENTS',
            'unit' => 'UNIT-ACADEMIC',
          ],
          'condition' => [
            ['role' => 'applicant'],
          ],
        ],
        [
          'fields' => [
            'supportGroup' => 'SG-STAFF',
            'unit' => 'UNIT-ADMIN',
          ],
          'condition' => [
            ['role' => 'other'],
          ],
        ],
      ],
    ];
    $plugin_id = 'efecte_webform_handler';
    $plugin_definition = [];

    // Create a partial mock that mocks the string translation method.
    $this->handler = $this->getMockBuilder(EfecteWebformHandler::class)
      ->setConstructorArgs([$configuration, $plugin_id, $plugin_definition])
      ->onlyMethods(['t'])
      ->getMock();

    // Mock the t() method to return a simple string.
    $this->handler->method('t')
      ->willReturnCallback(function ($string, array $args = []) {
        return $string;
      });
  }

  /**
   * Tests condition evaluation with simple field conditions.
   *
   * @covers ::evaluateFieldConditions
   * @dataProvider conditionEvaluationProvider
   */
  public function testEvaluateFieldConditions(array $mapping_config, array $data, bool $expected): void {
    $reflection = new \ReflectionClass($this->handler);
    $method = $reflection->getMethod('evaluateFieldConditions');
    $method->setAccessible(TRUE);

    // The method is static, so we call it directly on the class.
    $result = $method->invoke(NULL, $mapping_config, $data);
    $this->assertEquals($expected, $result);
  }

  /**
   * Data provider for condition evaluation tests.
   */
  public static function conditionEvaluationProvider(): array {
    return [
      'simple match' => [
        // Complete mapping config with fields and condition.
        [
          'fields' => [
            'supportGroup' => 'SG-TEST',
            'unit' => 'UNIT-TEST',
          ],
          'condition' => [
            ['role' => 'applicant'],
          ],
        ],
        // Data.
        ['role' => 'applicant'],
        TRUE,
      ],
      'simple no match' => [
        [
          'fields' => [
            'supportGroup' => 'SG-TEST',
            'unit' => 'UNIT-TEST',
          ],
          'condition' => [
            ['role' => 'applicant'],
          ],
        ],
        // Data.
        ['role' => 'other'],
        FALSE,
      ],
      'multiple fields AND' => [
        [
          'fields' => [
            'supportGroup' => 'SG-TEST',
            'unit' => 'UNIT-TEST',
          ],
          'condition' => [
            ['role' => 'applicant', 'programme' => 'master'],
          ],
        ],
        // Data.
        ['role' => 'applicant', 'programme' => 'master'],
        TRUE,
      ],
      'multiple fields AND partial match' => [
        [
          'fields' => [
            'supportGroup' => 'SG-TEST',
            'unit' => 'UNIT-TEST',
          ],
          'condition' => [
            ['role' => 'applicant', 'programme' => 'master'],
          ],
        ],
        // Data.
        ['role' => 'applicant', 'programme' => 'phd'],
        FALSE,
      ],
      'OR conditions first match' => [
        [
          'fields' => [
            'supportGroup' => 'SG-TEST',
            'unit' => 'UNIT-TEST',
          ],
          'condition' => [
            ['role' => 'applicant'],
            'or',
            ['role' => 'other'],
          ],
        ],
        // Data.
        ['role' => 'applicant'],
        TRUE,
      ],
      'OR conditions second match' => [
        [
          'fields' => [
            'supportGroup' => 'SG-TEST',
            'unit' => 'UNIT-TEST',
          ],
          'condition' => [
            ['role' => 'applicant'],
            'or',
            ['role' => 'other'],
          ],
        ],
        // Data.
        ['role' => 'other'],
        TRUE,
      ],
      'OR conditions no match' => [
        [
          'fields' => [
            'supportGroup' => 'SG-TEST',
            'unit' => 'UNIT-TEST',
          ],
          'condition' => [
            ['role' => 'applicant'],
            'or',
            ['role' => 'other'],
          ],
        ],
        // Data.
        ['role' => 'admin'],
        FALSE,
      ],
      'empty condition array' => [
        [
          'fields' => [
            'supportGroup' => 'SG-TEST',
            'unit' => 'UNIT-TEST',
          ],
          'condition' => [],
        ],
        // Data.
        ['role' => 'applicant'],
        TRUE,
      ],
      'missing condition' => [
        [
          'fields' => [
            'supportGroup' => 'SG-TEST',
            'unit' => 'UNIT-TEST',
          ],
        ],
        // Data.
        ['role' => 'applicant'],
        TRUE,
      ],
    ];
  }

  /**
   * Tests getMappedFields method.
   *
   * @covers ::getMappedFields
   */
  public function testGetMappedFields(): void {
    $data = ['role' => 'applicant'];

    $reflection = new \ReflectionClass($this->handler);
    $method = $reflection->getMethod('getMappedFields');
    $method->setAccessible(TRUE);

    $result = $method->invoke($this->handler, $data);

    // The method returns the fields array from the matching mapping.
    $expected = [
      'supportGroup' => 'SG-STUDENTS',
      'unit' => 'UNIT-ACADEMIC',
    ];

    $this->assertEquals($expected, $result);
  }

  /**
   * Tests getMappedFields method with second mapping match.
   *
   * @covers ::getMappedFields
   */
  public function testGetMappedFieldsSecondMatch(): void {
    $data = ['role' => 'other'];

    $reflection = new \ReflectionClass($this->handler);
    $method = $reflection->getMethod('getMappedFields');
    $method->setAccessible(TRUE);

    $result = $method->invoke($this->handler, $data);

    // Should match the second mapping.
    $expected = [
      'supportGroup' => 'SG-STAFF',
      'unit' => 'UNIT-ADMIN',
    ];

    $this->assertEquals($expected, $result);
  }

  /**
   * Tests getMappedFields method with no matching conditions.
   *
   * @covers ::getMappedFields
   */
  public function testGetMappedFieldsNoMatch(): void {
    // Create handler with no matching conditions.
    $configuration = [
      'field_mappings' => [
        [
          'fields' => [
            'supportGroup' => 'SG-1234',
            'unit' => 'UNIT-5678',
          ],
          'condition' => [
            ['role' => 'applicant'],
          ],
        ],
      ],
    ];

    $handler = $this->getMockBuilder(EfecteWebformHandler::class)
      ->setConstructorArgs([$configuration, 'test', []])
      ->onlyMethods([])
      ->getMock();

    // No matching condition.
    $data = ['role' => 'other'];

    $reflection = new \ReflectionClass($handler);
    $method = $reflection->getMethod('getMappedFields');
    $method->setAccessible(TRUE);

    $result = $method->invoke($handler, $data);

    // Should return empty array when no conditions match.
    $this->assertEquals([], $result);
  }

  /**
   * Tests getMappedFields method with empty mappings.
   *
   * @covers ::getMappedFields
   */
  public function testGetMappedFieldsEmptyMappings(): void {
    // Create handler with empty mappings.
    $configuration = ['field_mappings' => []];

    $handler = $this->getMockBuilder(EfecteWebformHandler::class)
      ->setConstructorArgs([$configuration, 'test', []])
      ->onlyMethods([])
      ->getMock();

    $data = ['role' => 'applicant'];

    $reflection = new \ReflectionClass($handler);
    $method = $reflection->getMethod('getMappedFields');
    $method->setAccessible(TRUE);

    $result = $method->invoke($handler, $data);

    // Should return empty array when no mappings exist.
    $this->assertEquals([], $result);
  }

  /**
   * Tests getMappedFields method with fallback mapping (no condition).
   *
   * @covers ::getMappedFields
   */
  public function testGetMappedFieldsFallback(): void {
    // Create handler with fallback mapping.
    $configuration = [
      'field_mappings' => [
        [
          'fields' => [
            'supportGroup' => 'SG-SPECIFIC',
            'unit' => 'UNIT-SPECIFIC',
          ],
          'condition' => [
            ['role' => 'student'],
          ],
        ],
        [
          'fields' => [
            'supportGroup' => 'SG-FALLBACK',
            'unit' => 'UNIT-FALLBACK',
          ],
          // No condition = always matches.
        ],
      ],
    ];

    $handler = $this->getMockBuilder(EfecteWebformHandler::class)
      ->setConstructorArgs([$configuration, 'test', []])
      ->getMock();

    // Data that doesn't match the first condition should match fallback.
    $data = ['role' => 'other'];

    $reflection = new \ReflectionClass($handler);
    $method = $reflection->getMethod('getMappedFields');
    $method->setAccessible(TRUE);

    $result = $method->invoke($handler, $data);

    $expected = [
      'supportGroup' => 'SG-FALLBACK',
      'unit' => 'UNIT-FALLBACK',
    ];

    $this->assertEquals($expected, $result);
  }

  /**
   * Tests form validation with the personal identity code regex pattern.
   *
   * @covers ::validateForm
   * @dataProvider identityCodeRegexProvider
   */
  public function testValidateForm(string $test_string, bool $should_match): void {
    $form = [];
    $form_state = $this->createMock(FormStateInterface::class);

    $form_state->method('getValues')->willReturn([
      'test_field' => $test_string,
    ]);

    $error_calls = [];
    $form_state->method('setErrorByName')
      ->willReturnCallback(function ($field, $message) use (&$error_calls) {
        $error_calls[] = ['field' => $field, 'message' => $message];
      });

    $this->handler->validateForm($form, $form_state, $this->submission);

    if ($should_match) {
      $this->assertNotEmpty($error_calls, "Expected '{$test_string}' to match identity code pattern.");
      $this->assertStringContainsString(
        'Personal identity codes are not allowed',
        $error_calls[0]['message']
      );
    }
    else {
      $this->assertEmpty($error_calls, "Expected '{$test_string}' to NOT match identity code pattern.");
    }
  }

  /**
   * Data provider for regex pattern testing.
   */
  public static function identityCodeRegexProvider(): array {
    return [
      // Valid Finnish personal identity codes (should match)
      'century 1800s' => ['010101+123A', TRUE],
      'century 1900s' => ['010101-123A', TRUE],
      'century 2000s' => ['010101A123A', TRUE],
      'with numbers' => ['121280A1234', TRUE],
      'with letters' => ['050590+456Y', TRUE],

      // Invalid patterns (should NOT match)
      'too short date' => ['0101+123A', FALSE],
      'too long date' => ['0101011+123A', FALSE],
      'wrong century marker' => ['010101B123A', FALSE],
      'too short individual' => ['010101A12A', FALSE],
      'too long individual' => ['010101A1234A', FALSE],
      'no checksum' => ['010101A123', FALSE],
      'extra checksum' => ['010101A123AB', FALSE],

      // Edge cases.
      'in middle of text' => ['Text 010101A123X more text', TRUE],
      'at start' => ['010101A123X at start', TRUE],
      'at end' => ['at end 010101A123X', TRUE],
      'multiple codes' => ['010101A123X and 121280+456Y', TRUE],

      // Should not match.
      'phone number' => ['050-1234567', FALSE],
      'date only' => ['010101', FALSE],
      // Wrong century position.
      'similar format' => ['010101X123A', FALSE],
    ];
  }

}
