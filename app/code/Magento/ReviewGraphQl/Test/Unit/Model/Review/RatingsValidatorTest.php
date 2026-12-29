<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ReviewGraphQl\Test\Unit\Model\Review;

use Magento\Framework\DataObject;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\Uid;
use Magento\Review\Model\ResourceModel\Rating\Collection as RatingCollection;
use Magento\Review\Model\ResourceModel\Rating\CollectionFactory;
use Magento\Review\Model\Review;
use Magento\ReviewGraphQl\Model\Review\RatingsValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for the product review ratings validator
 */
class RatingsValidatorTest extends TestCase
{
    private const STORE_ID = 1;

    /**
     * Ratings available in the store: rating ID => option IDs
     */
    private const AVAILABLE_RATINGS = [
        1 => [1, 2, 3, 4, 5],
        4 => [16, 17, 18, 19, 20],
    ];

    /**
     * @var RatingCollection|MockObject
     */
    private $ratingCollectionMock;

    /**
     * @var RatingsValidator
     */
    private $validator;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->ratingCollectionMock = $this->createMock(RatingCollection::class);
        $collectionFactoryStub = $this->createStub(CollectionFactory::class);
        $collectionFactoryStub->method('create')->willReturn($this->ratingCollectionMock);

        $this->validator = new RatingsValidator($collectionFactoryStub, new Uid());
    }

    /**
     * Test that ratings available in the store are accepted
     *
     * @param array $ratings
     */
    #[DataProvider('validRatingsDataProvider')]
    public function testValidRatingsAreAccepted(array $ratings): void
    {
        $this->mockAvailableRatings(self::AVAILABLE_RATINGS);

        $this->validator->validate($ratings, self::STORE_ID);
    }

    /**
     * @return array
     */
    public static function validRatingsDataProvider(): array
    {
        return [
            'all available ratings' => [[self::rating('1', '5'), self::rating('4', '16')]],
            'only some of the available ratings' => [[self::rating('4', '20')]],
        ];
    }

    /**
     * Test that invalid ratings are rejected
     *
     * @param array $ratings
     * @param string $expectedMessage
     */
    #[DataProvider('invalidRatingsDataProvider')]
    public function testInvalidRatingsAreRejected(array $ratings, string $expectedMessage): void
    {
        $this->mockAvailableRatings(self::AVAILABLE_RATINGS);

        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->validator->validate($ratings, self::STORE_ID);
    }

    /**
     * @return array
     */
    public static function invalidRatingsDataProvider(): array
    {
        return [
            'no ratings' => [
                [],
                'At least one rating is required.',
            ],
            'malformed rating ID' => [
                [['id' => '4', 'value_id' => 'MjA=']],
                'Value of uid "4" is incorrect.',
            ],
            'malformed value ID' => [
                [['id' => 'NA==', 'value_id' => 'xyz']],
                'Value of uid "xyz" is incorrect.',
            ],
            'rating that is not available' => [
                [self::rating('999', '20')],
                'Rating with ID "OTk5" is not available.',
            ],
            'value that does not exist' => [
                [self::rating('4', '999')],
                'Value ID "OTk5" is not valid for rating ID "NA==".',
            ],
            'value that belongs to another rating' => [
                [self::rating('4', '5')],
                'Value ID "NQ==" is not valid for rating ID "NA==".',
            ],
            'same rating with different values' => [
                [self::rating('4', '16'), self::rating('4', '20')],
                'Rating with ID "NA==" is submitted more than once.',
            ],
            'invalid rating after a valid one' => [
                [self::rating('1', '5'), self::rating('4', '999')],
                'Value ID "OTk5" is not valid for rating ID "NA==".',
            ],
        ];
    }

    /**
     * Test that a review can be submitted without ratings when the store has none
     */
    public function testEmptyRatingsAreAcceptedWhenStoreHasNoRatings(): void
    {
        $this->mockAvailableRatings([]);

        $this->validator->validate([], self::STORE_ID);
    }

    /**
     * Mock the collection of active product ratings assigned to the store
     *
     * @param array $availableRatings
     */
    private function mockAvailableRatings(array $availableRatings): void
    {
        $ratings = [];
        foreach ($availableRatings as $ratingId => $optionIds) {
            $options = [];
            foreach ($optionIds as $optionId) {
                $options[] = new DataObject(['option_id' => (string) $optionId]);
            }
            $ratings[] = new DataObject(['rating_id' => (string) $ratingId, 'options' => $options]);
        }

        $this->ratingCollectionMock->expects($this->once())
            ->method('addEntityFilter')
            ->with(Review::ENTITY_PRODUCT_CODE)
            ->willReturnSelf();
        $this->ratingCollectionMock->expects($this->once())
            ->method('setStoreFilter')
            ->with(self::STORE_ID)
            ->willReturnSelf();
        $this->ratingCollectionMock->expects($this->once())
            ->method('setActiveFilter')
            ->with(true)
            ->willReturnSelf();
        $this->ratingCollectionMock->expects($this->once())
            ->method('addOptionToItems')
            ->willReturnSelf();
        $this->ratingCollectionMock->method('getItems')->willReturn($ratings);
    }

    /**
     * Get rating input with encoded IDs
     *
     * @param string $ratingId
     * @param string $optionId
     * @return array
     */
    private static function rating(string $ratingId, string $optionId): array
    {
        $uid = new Uid();

        return ['id' => $uid->encode($ratingId), 'value_id' => $uid->encode($optionId)];
    }
}
