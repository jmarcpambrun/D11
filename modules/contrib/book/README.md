# Book module

A book is a set of nodes tied together in a hierarchical structure, with
chapters, sections, and subsections. You can use books for manuals, site
resource guides, Frequently Asked Questions (FAQ), novel, or curricula.
Any content type can be added to a book, and a book can contain nodes of more
than one content type.

For a full description of the module, visit the
[project page](https://drupal.org/project/book).

Submit bug reports and feature suggestions, or track changes in the
[issue queue](https://drupal.org/project/issues/book).

## Table of contents

- Installation
- Configuration
- Custom development
- Enhancements
- Alternatives
- Maintainers

## Installation

Install as you would normally install a contributed Drupal module. For further
information, see
[Installing Drupal Modules](https://www.drupal.org/docs/extending-drupal/installing-drupal-modules).

## Configuration

Recommend reading https://www.drupal.org/docs/contributed-modules/book/overview

## Custom development

### Custom node bundle classes

If your site defines a custom node bundle class for a content type that is also
configured as a book-allowed type, that class must implement
`\Drupal\book\BookInterface`.

The simplest approach is to implement the interface directly on your bundle
class and add the required `getBook()`, `setBook()`, and `setBookKey()` methods.

```php
use Drupal\book\BookInterface;
use Drupal\node\Entity\Node;

class MyNode extends Node implements MyNodeInterface, BookInterface {

  protected array $book;

  public function getBook(): array {
    return $this->book ?? [];
  }

  public function setBook(array $value): static {
    $this->book = $value;
    return $this;
  }

  public function setBookKey(string $key, mixed $value): static {
    $this->book[$key] = $value;
    return $this;
  }

}
```

If you prefer to keep book concerns out of your base bundle class, create a
subclass that extends it and implements `BookInterface`, then assign that
subclass only to your book-allowed types in `hook_entity_bundle_info_alter`.

## Enhancements/Alternatives

Modules that provide additional support for book:

* [Book PDF](https://www.drupal.org/project/book_pdf) - This module provides a means to print books and relies on a third party library for pdf generation.
* [Book Access Code](https://www.drupal.org/project/book_access_code) - Provide arbitrary access to books by exposing them to those that have a book code.
  This could be used in many ways.
* [Custom book block](https://www.drupal.org/project/custom_book_block) - A more configurable version of the navigation block
* [Book tree menu](https://www.drupal.org/project/book_tree_menu) - Book Tree Menu enhances the default book navigation
* [Booktree](https://www.drupal.org/project/booktree) - Booktree module - take as input a series of Book nodes and create a tree-like structure using Book node
  relationships. Similar to booktree_menu.
* [Sync book index to Drupal core menu](https://www.drupal.org/project/book_menu_sync) - module provides an easy-to-use solution for converting a Drupal
  book structure into a standard Drupal menu.
* [Book Organizer](https://www.drupal.org/project/book_organizer) - Book Organizer delivers a clean, Views-powered administration experience for Drupal book module.

## Alternatives

- [Entity Reference Hierarchy](https://www.drupal.org/project/entity_hierarchy)

## Maintainers

- Peter Wolanin [pwolanin](https://www.drupal.org/u/pwolanin)
- Stephen Mustgrave - [smustgrave](https://www.drupal.org/u/smustgrave)
