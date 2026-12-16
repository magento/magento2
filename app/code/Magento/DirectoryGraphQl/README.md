# Magento_DirectoryGraphQl module

This module provides type and resolver information for the GraphQl module to generate directory information endpoints.

Request `available_regions { code iso_code }` in `country` or `countries` to get both
the stored region code and the ISO 3166-2 suffix. For Cherkasy these are `UA-71` and `71`.
The `iso_code` field is null when there is no unique mapping.
