<?php
namespace iboxs\basic\lib\image;

use Imagick;
use InvalidArgumentException;
use RuntimeException;

class Pdf
{
    private ?Imagick $pdf = null;
    private ?string $sourceFile = null;

    /**
     * 加载本地 PDF 文件。
     * @param string|null $file PDF 文件路径，不传时可通过图片创建 PDF
     * @return void
     */
    public function __construct($file = null)
    {
        if ($file !== null) {
            $this->load($file);
        }
    }

    /**
     * 加载本地 PDF 文件。
     * @param string $file PDF 文件路径
     * @return $this
     */
    public function load($file)
    {
        if (!is_string($file) || $file === '' || !is_file($file) || !is_readable($file)) {
            throw new InvalidArgumentException('PDF 文件不存在或不可读取');
        }
        if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'pdf') {
            throw new InvalidArgumentException('文件必须为 PDF 格式');
        }
        $pdf = new Imagick();
        $pdf->pingImage($file);
        $this->pdf = $pdf;
        $this->sourceFile = $file;
        return $this;
    }

    /**
     * 将 PDF 指定页面或全部页面转换为图片。
     * @param int|string|null $page 页码或范围表达式，从 1 开始；支持 1-5、5,6,7、1-5;5,6,7，不传时转换全部页面
     * @param string $format 图片格式，默认为 png
     * @param int $resolution 转换分辨率，默认为 150 DPI
     * @return Imagick 转换后的图片对象
     */
    public function toImage($page = null, $format = 'png', $resolution = 150): Imagick
    {
        $this->positive($resolution, '转换分辨率');
        if (!is_string($format) || $format === '') {
            throw new InvalidArgumentException('图片格式不能为空');
        }
        $source = $this->requirePdf();
        $count = $source->getNumberImages();
        $pages = $this->parsePages($page, $count);
        $images = new Imagick();
        foreach ($pages as $index) {
            if ($this->sourceFile !== null) {
                $image = new Imagick();
                $image->setResolution($resolution, $resolution);
                if (!$image->readImage($this->sourceFile . '[' . $index . ']')) {
                    throw new RuntimeException('PDF 第 ' . ($index + 1) . ' 页转换失败');
                }
                $images->addImage($image->getImage());
                $image->clear();
            } else {
                $source->setIteratorIndex($index);
                $images->addImage($source->getImage());
            }
        }
        foreach ($images as $image) {
            $image->setImageFormat($format);
            $image->setImagePage(0, 0, 0, 0);
        }
        return $images;
    }

    /**
     * 将图片或图片文件转换为单页 PDF。
     * @param Imagick|string $images Imagick 图片对象或本地图片路径
     * @param string|null $file PDF 保存路径，不传时仅返回对象
     * @return Imagick 转换后的 PDF 对象
     */
    public function imagesToPdf($images, $file = null): Imagick
    {
        if ($images instanceof Imagick) {
            $pdf = clone $images;
        } elseif (is_string($images) && $images !== '' && is_file($images) && is_readable($images)) {
            $pdf = new Imagick($images);
        } else {
            throw new InvalidArgumentException('图片必须为 Imagick 对象或可读取的本地图片文件');
        }
        $pdf->setImageFormat('pdf');
        $this->savePdf($pdf, $file);
        $this->pdf = clone $pdf;
        $this->sourceFile = null;
        return $pdf;
    }

    /**
     * 合并多个 PDF 文件。
     * @param array $files PDF 文件路径列表，按数组顺序合并
     * @param string|null $output 合并后 PDF 保存路径，不传时仅返回对象
     * @return Imagick 合并后的 PDF 对象
     */
    public function merge(array $files, $output = null): Imagick
    {
        if ($files === []) {
            throw new InvalidArgumentException('PDF 文件列表不能为空');
        }
        $merged = new Imagick();
        foreach ($files as $file) {
            if (!is_string($file) || $file === '' || !is_file($file) || !is_readable($file) || strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'pdf') {
                throw new InvalidArgumentException('PDF 文件列表包含无效文件');
            }
            $part = new Imagick($file);
            foreach ($part as $page) {
                $merged->addImage(clone $page);
            }
            $part->clear();
        }
        $merged->setImageFormat('pdf');
        $this->savePdf($merged, $output);
        $this->pdf = clone $merged;
        $this->sourceFile = null;
        return $merged;
    }

    /**
     * 将当前 PDF 按页拆分并保存为独立 PDF 文件。
     * @param string $directory 保存目录，必须已存在且可写
     * @param string $prefix 输出文件名前缀
     * @return array 保存后的 PDF 文件路径列表
     */
    public function split($directory, $prefix = 'page_'): array
    {
        if (!is_string($directory) || !is_dir($directory) || !is_writable($directory)) {
            throw new InvalidArgumentException('保存目录不存在或不可写');
        }
        if (!is_string($prefix)) {
            throw new InvalidArgumentException('文件名前缀必须为字符串');
        }
        $source = $this->requirePdf();
        $paths = [];
        foreach ($source as $index => $page) {
            $single = new Imagick();
            $single->addImage(clone $page);
            $single->setImageFormat('pdf');
            $path = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $prefix . ($index + 1) . '.pdf';
            if (!$single->writeImages($path, true)) {
                $single->clear();
                throw new RuntimeException('拆分 PDF 保存失败：' . $path);
            }
            $paths[] = $path;
            $single->clear();
        }
        return $paths;
    }

    /**
     * 提取 PDF 指定页面并转换为图片。
     * @param int|string|null $page 页码或范围表达式，从 1 开始，支持 1-5、5,6,7 和分号组合；不传时提取全部页面
     * @param string $format 图片格式，默认为 png
     * @param int $resolution 转换分辨率，默认为 150 DPI
     * @return Imagick 提取后的图片对象
     */
    public function extractPage($page, $format = 'png', $resolution = 150): Imagick
    {
        return $this->toImage($page, $format, $resolution);
    }

    /**
     * 保存当前 PDF 到指定路径。
     * @param string $file PDF 保存路径
     * @return string 保存后的 PDF 文件路径
     */
    public function save($file)
    {
        $this->savePdf($this->requirePdf(), $file);
        return $file;
    }

    /**
     * 获取当前 PDF 的 Imagick 对象。
     * @return Imagick PDF 资源对象
     */
    public function getImageResource(): Imagick
    {
        return $this->requirePdf();
    }

    /**
     * 获取当前 PDF 的二进制内容。
     * @return string PDF 二进制内容
     */
    public function uploadBlob(): string
    {
        $pdf = clone $this->requirePdf();
        $pdf->setImageFormat('pdf');
        return $pdf->getImagesBlob();
    }

    /**
     * 获取指针位于开头的 PDF 可读流。
     * @return resource|false 可读流资源，创建失败时返回 false
     */
    public function toStream()
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            return false;
        }
        $blob = $this->uploadBlob();
        $length = strlen($blob);
        $written = 0;
        while ($written < $length) {
            $count = fwrite($stream, substr($blob, $written));
            if ($count === false || $count === 0) {
                fclose($stream);
                return false;
            }
            $written += $count;
        }
        rewind($stream);
        return $stream;
    }

    private function requirePdf(): Imagick
    {
        if ($this->pdf === null) {
            throw new RuntimeException('请先加载 PDF 或通过图片创建 PDF');
        }
        return $this->pdf;
    }

    private function parsePages($selection, int $pageCount): array
    {
        if ($pageCount < 1) {
            throw new RuntimeException('PDF 不包含可读取页面');
        }
        if ($selection === null || $selection === '') {
            return range(0, $pageCount - 1);
        }
        if (is_int($selection)) {
            $selection = (string) $selection;
        }
        if (!is_string($selection)) {
            throw new InvalidArgumentException('页码必须为整数或页码范围字符串');
        }
        $pages = [];
        foreach (preg_split('/[;,]/', $selection) as $part) {
            $part = trim($part);
            if ($part === '') {
                throw new InvalidArgumentException('页码表达式不能包含空项');
            }
            if (preg_match('/^(\d+)\s*-\s*(\d+)$/', $part, $matches)) {
                $start = (int) $matches[1];
                $end = (int) $matches[2];
                if ($start < 1 || $end < $start || $end > $pageCount) {
                    throw new InvalidArgumentException('PDF 页码范围无效或超出范围');
                }
                for ($number = $start; $number <= $end; $number++) {
                    $pages[] = $number - 1;
                }
                continue;
            }
            if (!preg_match('/^\d+$/', $part)) {
                throw new InvalidArgumentException('无法识别页码表达式：' . $part);
            }
            $number = (int) $part;
            if ($number < 1 || $number > $pageCount) {
                throw new InvalidArgumentException('PDF 页码超出范围');
            }
            $pages[] = $number - 1;
        }
        return $pages;
    }

    private function positive($value, string $name): void
    {
        if (!is_numeric($value) || $value <= 0) {
            throw new InvalidArgumentException($name . '必须为正数');
        }
    }

    private function savePdf(Imagick $pdf, $file): void
    {
        if ($file === null) {
            return;
        }
        if (!is_string($file) || $file === '') {
            throw new InvalidArgumentException('PDF 保存路径不能为空');
        }
        $output = clone $pdf;
        $output->setImageFormat('pdf');
        if (!$output->writeImages($file, true)) {
            throw new RuntimeException('PDF 保存失败');
        }
    }
}
