<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ReviewGraphQl\Model\Review;

use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\Uid;
use Magento\Review\Model\ResourceModel\Rating\Collection as RatingCollection;
use Magento\Review\Model\ResourceModel\Rating\CollectionFactory as RatingCollectionFactory;
use Magento\Review\Model\Review;

/**
 * Validate the ratings submitted with a product review
 */
class RatingsValidator
{
    /**
     * @var RatingCollectionFactory
     */
    private $ratingCollectionFactory;

    /**
     * @var Uid
     */
    private $uidEncoder;

    /**
     * @param RatingCollectionFactory $ratingCollectionFactory
     * @param Uid $uidEncoder
     */
    public function __construct(RatingCollectionFactory $ratingCollectionFactory, Uid $uidEncoder)
    {
        $this->ratingCollectionFactory = $ratingCollectionFactory;
        $this->uidEncoder = $uidEncoder;
    }

    /**
     * Check that every rating is available in the store, has a valid value and is submitted only once
     *
     * @param array $ratings
     * @param int $storeId
     *
     * @return void
     *
     * @throws GraphQlInputException
     */
    public function validate(array $ratings, int $storeId): void
    {
        $availableOptions = $this->getAvailableOptions($storeId);

        if (!$ratings && $availableOptions) {
            throw new GraphQlInputException(__('At least one rating is required.'));
        }

        $submittedRatings = [];
        foreach ($ratings as $rating) {
            $ratingId = (string) $this->uidEncoder->decode($rating['id']);
            $optionId = (string) $this->uidEncoder->decode($rating['value_id']);

            if (!isset($availableOptions[$ratingId])) {
                throw new GraphQlInputException(__('Rating with ID "%1" is not available.', $rating['id']));
            }
            if (isset($submittedRatings[$ratingId])) {
                throw new GraphQlInputException(
                    __('Rating with ID "%1" is submitted more than once.', $rating['id'])
                );
            }
            if (!isset($availableOptions[$ratingId][$optionId])) {
                throw new GraphQlInputException(
                    __('Value ID "%1" is not valid for rating ID "%2".', $rating['value_id'], $rating['id'])
                );
            }

            $submittedRatings[$ratingId] = true;
        }
    }

    /**
     * Get option IDs of the active product ratings assigned to the store, grouped by rating ID
     *
     * @param int $storeId
     *
     * @return array
     */
    private function getAvailableOptions(int $storeId): array
    {
        /** @var RatingCollection $ratingCollection */
        $ratingCollection = $this->ratingCollectionFactory->create();
        $ratingCollection->addEntityFilter(Review::ENTITY_PRODUCT_CODE)
            ->setStoreFilter($storeId)
            ->setActiveFilter(true)
            ->addOptionToItems();

        $availableOptions = [];
        foreach ($ratingCollection->getItems() as $rating) {
            $ratingId = $rating->getData('rating_id');
            $availableOptions[$ratingId] = [];
            foreach ($rating->getData('options') ?? [] as $option) {
                $availableOptions[$ratingId][$option->getData('option_id')] = true;
            }
        }

        return $availableOptions;
    }
}
