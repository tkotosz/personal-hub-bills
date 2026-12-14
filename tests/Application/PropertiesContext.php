<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ArchiveProperty\ArchiveProperty;
use App\Application\CreateProperty\CreateProperty;
use App\Application\CreateProperty\Data\NewProperty;
use App\Application\ForgetIdentifier\Data\IdentifierToForget;
use App\Application\ForgetIdentifier\ForgetIdentifier;
use App\Application\Shared\AddressInput;
use App\Application\Shared\ById;
use App\Application\ShowProperty\ShowProperty;
use App\Application\UpdateProperty\Data\PropertyChange;
use App\Application\UpdateProperty\UpdateProperty;
use App\Application\Views\IdentifierView;
use App\Application\Views\PropertyView;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about properties: adding, renaming, archiving them, and what they know. */
final readonly class PropertiesContext implements Context
{
    public function __construct(private Pipelines $pipelines, private LastResult $last)
    {
    }

    #[Given('these properties:')]
    public function theseProperties(TableNode $table): void
    {
        foreach ($table->getColumnsHash() as $row) {
            $this->add($row['name'], new AddressInput(
                $row['postcode'],
                $row['city'],
                $row['street'],
                $row['number'],
                $row['floor/door'] === '' ? null : $row['floor/door'],
            ));
            Assert::isInstanceOf($this->last->value, PropertyView::class);
        }
    }

    #[When('/^the owner adds the property "([^"]*)" at "([^"]*)" (\S+), "([^"]*)" in (\S+) (\S+)$/')]
    public function addsTheProperty(
        string $name,
        string $street,
        string $number,
        string $floorDoor,
        string $postcode,
        string $city,
    ): void {
        $this->add($name, new AddressInput($postcode, $city, $street, $number, $floorDoor === '' ? null : $floorDoor));
    }

    #[When('the owner renames :name to :newName')]
    public function renames(string $name, string $newName): void
    {
        $this->last->value = $this->pipelines->run(
            UpdateProperty::class,
            new PropertyChange($this->last->property($name), $newName, null),
        );
        Assert::isInstanceOf($this->last->value, PropertyView::class);
    }

    #[Given('the owner archived :name')]
    public function archived(string $name): void
    {
        $this->last->value = $this->pipelines->run(ArchiveProperty::class, new ById($this->last->property($name)));
        Assert::isInstanceOf($this->last->value, PropertyView::class);
    }

    #[When('the owner makes :name forget the identifier :value')]
    public function forgets(string $name, string $value): void
    {
        $this->last->value = $this->pipelines->run(
            ForgetIdentifier::class,
            new IdentifierToForget($this->last->property($name), $value),
        );
    }

    #[Then('the property :name is at :address')]
    public function isAt(string $name, string $address): void
    {
        Assert::same($this->view($name)->property->address->asString(), $address);
    }

    #[Then(':name knows the identifier :value')]
    public function knows(string $name, string $value): void
    {
        Assert::notNull($this->identifier($name, $value), "$name does not know $value");
    }

    #[Then(':name does not know the identifier :value')]
    public function doesNotKnow(string $name, string $value): void
    {
        Assert::null($this->identifier($name, $value), "$name knows $value");
    }

    #[Then('the identifier :value of :name is ambiguous')]
    public function isAmbiguous(string $value, string $name): void
    {
        Assert::true($this->identifier($name, $value)?->ambiguous === true, "$value of $name is not ambiguous");
    }

    private function add(string $name, AddressInput $address): void
    {
        $this->last->value = $this->pipelines->run(CreateProperty::class, new NewProperty($name, $address));
        if ($this->last->value instanceof PropertyView) {
            $this->last->properties[$name] = $this->last->value->property->id;
        }
    }

    private function view(string $name): PropertyView
    {
        $view = $this->pipelines->run(ShowProperty::class, new ById($this->last->property($name)));
        Assert::isInstanceOf($view, PropertyView::class);

        return $view;
    }

    private function identifier(string $name, string $value): ?IdentifierView
    {
        foreach ($this->view($name)->identifiers as $identifier) {
            if ($identifier->value === $value) {
                return $identifier;
            }
        }

        return null;
    }
}
