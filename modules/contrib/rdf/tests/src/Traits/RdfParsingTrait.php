<?php

namespace Drupal\Tests\rdf\Traits;

use Drupal\Core\Url;
use EasyRdf\Graph;
use EasyRdf\Parser\Rdfa;

/**
 * Defines a trait for parsing RDF properties from HTML.
 *
 * Relies on the composing test class providing drupalGet() — for functional
 * tests via UiHelperTrait (BrowserTestBase), and for kernel tests via
 * HttpKernelUiHelperTrait (KernelTestBase). Pulling in UiHelperTrait here
 * would conflict with HttpKernelUiHelperTrait's assertSession(): WebAssert
 * return type when composed into a kernel test.
 */
trait RdfParsingTrait {

  /**
   * Runs an easyrdf callback with E_DEPRECATED suppressed.
   */
  private function withEasyRdf(callable $callback): mixed {
    $previous = error_reporting(error_reporting() & ~E_DEPRECATED);
    try {
      return $callback();
    }
    finally {
      error_reporting($previous);
    }
  }

  /**
   * Checks if a html document contains a resource with a given property value.
   *
   * @param string $html
   *   The HTML to parse.
   * @param string $base_uri
   *   The base URI for the html being parsed.
   * @param string $resource
   *   The URI of the resource which should have the given property.
   * @param string $property
   *   The property being tested.
   * @param array $value
   *   The expected value. This should include the following keys:
   *   - type: one of literal, uri and bnode
   *   - value: the expected value
   *   - datatype: the expected datatype in URI format - e.g.
   *     - http://www.w3.org/2001/XMLSchema#integer
   *     - http://www.w3.org/2001/XMLSchema#dateTime
   *   - lang: language code of the property.
   *
   * @return bool
   *   TRUE if the property exists with the given value.
   *
   * @throws \EasyRdf\Exception
   */
  protected function hasRdfProperty(string $html, string $base_uri, string $resource, string $property, array $value): bool {
    return $this->withEasyRdf(function () use ($html, $base_uri, $resource, $property, $value): bool {
      $parser = new Rdfa();
      $graph = new Graph();
      $parser->parse($graph, $html, 'rdfa', $base_uri);
      return $graph->hasProperty($resource, $property, $value);
    });
  }

  /**
   * Checks if a html document contains a resource with a given property value.
   *
   * @param string $html
   *   The HTML to parse.
   * @param string $base_uri
   *   The base URI for the html being parsed.
   * @param string $resource
   *   The URI of the resource which should have the given property.
   * @param string $parent_property
   *   The parent property being tested.
   * @param string $child_property
   *   The child property being tested.
   * @param array $value
   *   The expected value. This should include the following keys:
   *   - type: one of literal, uri and bnode
   *   - value: the expected value
   *   - datatype: the expected datatype in URI format - e.g.
   *     - http://www.w3.org/2001/XMLSchema#integer
   *     - http://www.w3.org/2001/XMLSchema#dateTime
   *   - lang: language code of the property.
   *
   * @return bool
   *   TRUE if the property exists with the given value.
   *
   * @throws \EasyRdf\Exception
   */
  protected function hasRdfChildProperty(string $html, string $base_uri, string $resource, string $parent_property, string $child_property, array $value): bool {
    return $this->withEasyRdf(function () use ($html, $base_uri, $resource, $parent_property, $child_property, $value): bool {
      $parser = new Rdfa();
      $graph = new Graph();
      $parser->parse($graph, $html, 'rdfa', $base_uri);
      $node = $graph->get($resource, $parent_property);
      return $graph->hasProperty($node, $child_property, $value);
    });
  }

  /**
   * Counts the number of resources of the provided type.
   *
   * @param \Drupal\Core\Url $url
   *   URL of the document.
   * @param string $base_uri
   *   The base URI for the html being parsed.
   * @param string $type
   *   Type of resource to count.
   *
   * @return int
   *   The number of resources of the provided type.
   *
   * @throws \EasyRdf\Exception
   */
  protected function getElementByRdfTypeCount(Url $url, string $base_uri, string $type): int {
    $html = $this->drupalGet($url);
    return $this->withEasyRdf(function () use ($html, $base_uri, $type): int {
      $parser = new Rdfa();
      $graph = new Graph();
      $parser->parse($graph, $html, 'rdfa', $base_uri);
      return count($graph->allOfType($type));
    });
  }

  /**
   * Gets type of RDF Element.
   *
   * @param \Drupal\Core\Url $url
   *   URL of the document.
   * @param string $base_uri
   *   The base URI for the html being parsed.
   * @param string $resource_uri
   *   The URI of the resource from where to get element.
   *
   * @return string|null
   *   The type of resource or NULL if the resource has no type.
   *
   * @throws \EasyRdf\Exception
   */
  protected function getElementRdfType(Url $url, string $base_uri, string $resource_uri): ?string {
    $html = $this->drupalGet($url);
    return $this->withEasyRdf(function () use ($html, $base_uri, $resource_uri): ?string {
      $parser = new Rdfa();
      $graph = new Graph();
      $parser->parse($graph, $html, 'rdfa', $base_uri);
      return $graph->type($resource_uri);
    });
  }

  /**
   * Checks if RDF Node property is blank.
   *
   * @param string $html
   *   The HTML to parse.
   * @param string $base_uri
   *   The base URI for the html being parsed.
   * @param string $resource_uri
   *   The URI of the resource which should have the given property.
   * @param string $property
   *   The property being tested.
   *
   * @return bool
   *   TRUE if the given property is blank.
   *
   * @throws \EasyRdf\Exception
   */
  protected function rdfElementIsBlankNode(string $html, string $base_uri, string $resource_uri, string $property): bool {
    return $this->withEasyRdf(function () use ($html, $base_uri, $resource_uri, $property): bool {
      $parser = new Rdfa();
      $graph = new Graph();
      $parser->parse($graph, $html, 'rdfa', $base_uri);
      return $graph->get($resource_uri, $property)->isBnode();
    });
  }

}
