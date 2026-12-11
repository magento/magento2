<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
namespace Magento\ImportExport\Model\Export\Adapter;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\File\Write;

/**
 * Export adapter csv.
 *
 * @api
 * @since 100.0.2
 */
class Csv extends AbstractAdapter
{
    private const RESULT_WRITTEN_TO_FILE = '__RESULT_WRITTEN_TO_FILE__';

    /**
     * Field delimiter.
     *
     * @var string
     */
    protected $_delimiter = ',';

    /**
     * Field enclosure character.
     *
     * @var string
     */
    protected $_enclosure = '"';

    /**
     * Source file handler.
     *
     * @var Write
     */
    protected $_fileHandler;

    /**
     * @var bool
     */
    private bool $fileExport = false;

    /**
     * @param Filesystem $filesystem
     * @param string|null $destination
     * @param string $destinationDirectoryCode
     * @param bool $fileExport
     */
    public function __construct(
        Filesystem $filesystem,
        $destination = null,
        $destinationDirectoryCode = DirectoryList::VAR_IMPORT_EXPORT,
        bool $fileExport = false
    ) {
        $this->fileExport = $fileExport;
        parent::__construct($filesystem, $destination, $destinationDirectoryCode);
    }

    /**
     * Object destructor
     *
     * @since 100.3.5
     */
    public function __destruct()
    {
        $this->destruct();
    }

    /**
     * Clean cached values
     *
     * @return void
     */
    public function destruct()
    {
        if (is_object($this->_fileHandler)) {
            $this->_fileHandler->close();
            $this->_fileHandler = null;
        }
        if ($this->_destination) {
            $this->resolveDestination();
        }
    }

    /**
     * Remove temporary destination
     *
     * @return void
     */
    private function resolveDestination(): void
    {
        // only temporary file located directly in var folder
        if (strpos($this->_destination, '/') === false) {
            $destination = $this->_destination;
            $this->_destination = null;
            $this->_directoryHandle->delete($destination);
        }
    }

    /**
     * Method called as last step of object instance creation. Can be overridden in child classes.
     *
     * @return $this
     */
    protected function _init()
    {
        $this->_fileHandler = $this->_directoryHandle->openFile($this->_destination, 'w');
        return $this;
    }

    /**
     * MIME-type for 'Content-Type' header.
     *
     * @return string
     */
    public function getContentType()
    {
        return 'text/csv';
    }

    /**
     * Return file extension for downloading.
     *
     * @return string
     */
    public function getFileExtension()
    {
        return 'csv';
    }

    /**
     * Set column names.
     *
     * @param array $headerColumns
     * @throws \Exception
     * @return $this
     */
    public function setHeaderCols(array $headerColumns)
    {
        if (null !== $this->_headerCols) {
            throw new LocalizedException(__('The header column names are already set.'));
        }
        if ($headerColumns) {
            foreach ($headerColumns as $columnName) {
                $this->_headerCols[$columnName] = false;
            }
            $this->_fileHandler->writeCsv(array_keys($this->_headerCols), $this->_delimiter, $this->_enclosure);
        }
        return $this;
    }

    /**
     * Write row data to source file.
     *
     * @param array $rowData
     * @throws \Exception
     * @return $this
     */
    public function writeRow(array $rowData)
    {
        if (null === $this->_headerCols) {
            $this->setHeaderCols(array_keys($rowData));
        }
        $this->_fileHandler->writeCsv(
            array_merge($this->_headerCols, array_intersect_key($rowData, $this->_headerCols)),
            $this->_delimiter,
            $this->_enclosure
        );
        return $this;
    }

    /**
     * Return CSV contents, or a completion marker in file-export mode.
     *
     * Ensure buffered writes are flushed before inspecting the completed file.
     *
     * @return string
     */
    public function getContents()
    {
        if ($this->_fileHandler) {
            $this->_fileHandler->flush();
            $this->_fileHandler->close();
            $this->_fileHandler = null;
        }

        if ($this->fileExport) {
            return $this->_directoryHandle->stat($this->_destination)['size'] > 0
                ? self::RESULT_WRITTEN_TO_FILE
                : '';
        }

        return parent::getContents();
    }
}
