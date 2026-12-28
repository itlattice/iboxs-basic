<?php
namespace iboxs\basic\lib\image;

use Imagick;
use ImagickDraw;
use ImagickPixel;
use InvalidArgumentException;
use RuntimeException;

class Image
{
    private ?Imagick $image = null;

    /**
     * 从本地文件加载图片。
     * @param string|null $file 图片文件路径，不传时不加载图片
     * @return void
     */
    public function __construct($file = null)
    {
        if ($file !== null) {
            if (!is_string($file) || !is_file($file) || !is_readable($file)) {
                throw new InvalidArgumentException('图片文件不存在或不可读取');
            }
            $this->image = new Imagick($file);
        }
    }

    /**
     * 生成固定宽度、自适应高度的文字图片。
     * @param string $text 文本内容
     * @param int $width 图片固定宽度
     * @param int $fontSize 字体大小
     * @param mixed $textColor 文字颜色
     * @param string $fontFile 字体文件路径
     * @param mixed $background 背景颜色，支持透明
     * @param array $options 其他选项，支持 line_height、max_height、overflow（clip|ellipsis）
     * @return $this
     */
    public function createTextImage($text, $width, $fontSize, $textColor, $fontFile, $background = 'transparent', $options = [])
    {
        $this->positive($width, '图片宽度');
        $draw = $this->textDraw($fontSize, $textColor, $fontFile);
        $measure = new Imagick();
        $lines = $this->wrapLines($measure, $draw, (string) $text, $width);
        $lineHeight = $this->lineHeight($measure, $draw, $options);
        $height = max(1, (int) ceil(count($lines) * $lineHeight));
        $maxHeight = $options['max_height'] ?? 0;
        $overflow = $options['overflow'] ?? 'clip';
        if (!in_array($overflow, ['clip', 'ellipsis'], true)) {
            throw new InvalidArgumentException('overflow 必须为 clip 或 ellipsis');
        }
        if (!is_numeric($maxHeight) || $maxHeight < 0) {
            throw new InvalidArgumentException('max_height 必须为非负数');
        }
        if ($maxHeight > 0 && $height > $maxHeight) {
            $height = (int) $maxHeight;
            $this->positive($height, 'max_height');
            if ($overflow === 'ellipsis') {
                $visible = (int) floor($height / $lineHeight);
                $lines = array_slice($lines, 0, $visible);
                if ($visible > 0) {
                    $last = count($lines) - 1;
                    $lines[$last] = $this->ellipsize($measure, $draw, $lines[$last], $width);
                }
            }
        }
        $image = new Imagick();
        $image->newImage((int) $width, $height, $this->pixel($background), 'png');
        $this->drawLines($image, $draw, $lines, 0, 0, $lineHeight);
        $this->image = $image;
        return $this;
    }

    /**
     * 添加文字到图片上。
     * @param string $text 要添加的文字内容
     * @param int $size 字体大小
     * @param int $angle 文字旋转角度
     * @param int $x 文字起始点的 X 坐标
     * @param int $y 文字起始点的 Y 坐标
     * @param mixed $color 文字颜色
     * @param string $fontFile 字体文件路径
     * @param array $options 其他选项，支持 gravity
     * @return $this
     */
    public function addText($text, $size, $angle, $x, $y, $color, $fontFile, $options = [])
    {
        $draw = $this->textDraw($size, $color, $fontFile);
        if (isset($options['gravity'])) {
            $draw->setGravity($options['gravity']);
        }
        $this->requireImage()->annotateImage($draw, $x, $y, $angle, (string) $text);
        return $this;
    }

    /**
     * 按指定宽度自动换行并绘制文字。
     * @param string $text 文本内容
     * @param int $size 字体大小
     * @param int $x 绘制区域左上角 X 坐标
     * @param int $y 绘制区域左上角 Y 坐标
     * @param int $width 文本最大宽度
     * @param mixed $color 文字颜色
     * @param string $fontFile 字体文件路径
     * @param array $options 其他选项，支持 line_height
     * @return $this
     */
    public function addWrapText($text, $size, $x, $y, $width, $color, $fontFile, $options = [])
    {
        $this->positive($width, '文本宽度');
        $image = $this->requireImage();
        $draw = $this->textDraw($size, $color, $fontFile);
        $lines = $this->wrapLines($image, $draw, (string) $text, $width);
        $this->drawLines($image, $draw, $lines, $x, $y, $this->lineHeight($image, $draw, $options));
        return $this;
    }

    /**
     * 将图片指定区域合成到当前图片。
     * @param Imagick|GdImage|string $srcImage 来源图片对象或本地文件路径
     * @param int $dstX 目标图片上的 X 坐标
     * @param int $dstY 目标图片上的 Y 坐标
     * @param int $srcX 来源图片区域的 X 坐标
     * @param int $srcY 来源图片区域的 Y 坐标
     * @param int $srcW 来源图片区域的宽度
     * @param int $srcH 来源图片区域的高度
     * @return $this
     */
    public function addImg($srcImage, $dstX, $dstY, $srcX, $srcY, $srcW, $srcH)
    {
        $image = $this->requireImage();
        $this->positive($srcW, '来源宽度');
        $this->positive($srcH, '来源高度');
        if ($srcX < 0 || $srcY < 0) {
            throw new InvalidArgumentException('来源坐标不能为负数');
        }
        if ($srcImage instanceof Imagick) {
            $source = clone $srcImage;
        } elseif (is_string($srcImage) && is_file($srcImage) && is_readable($srcImage)) {
            $source = new Imagick($srcImage);
        } elseif (class_exists('GdImage', false) && $srcImage instanceof \GdImage) {
            ob_start();
            try {
                if (!imagepng($srcImage)) {
                    throw new RuntimeException('无法读取 GD 图片');
                }
                $blob = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $source = new Imagick();
            $source->readImageBlob($blob);
        } else {
            throw new InvalidArgumentException('来源图片必须是可读取的本地文件、Imagick 或 GdImage');
        }
        if ($srcX + $srcW > $source->getImageWidth() || $srcY + $srcH > $source->getImageHeight()) {
            throw new InvalidArgumentException('来源区域超出图片范围');
        }
        $source->cropImage((int) $srcW, (int) $srcH, (int) $srcX, (int) $srcY);
        $source->setImagePage(0, 0, 0, 0);
        $image->compositeImage($source, Imagick::COMPOSITE_OVER, (int) $dstX, (int) $dstY);
        return $this;
    }

    /**
     * 等比例缩放图片至指定范围内。
     * @param int $maxWidth 最大宽度
     * @param int $maxHeight 最大高度，默认为 0，表示仅限制宽度
     * @return $this
     */
    public function resize($maxWidth, $maxHeight = 0)
    {
        $this->positive($maxWidth, '最大宽度');
        if (!is_numeric($maxHeight) || $maxHeight < 0) {
            throw new InvalidArgumentException('最大高度必须为非负数');
        }
        $image = $this->requireImage();
        $ratio = $maxWidth / $image->getImageWidth();
        if ($maxHeight > 0) {
            $ratio = min($ratio, $maxHeight / $image->getImageHeight());
        }
        $image->resizeImage(max(1, (int) round($image->getImageWidth() * $ratio)), max(1, (int) round($image->getImageHeight() * $ratio)), Imagick::FILTER_LANCZOS, 1);
        return $this;
    }

    /**
     * 裁剪图片。
     * @param int $x 裁剪区域起始 X 坐标
     * @param int $y 裁剪区域起始 Y 坐标
     * @param int $width 裁剪宽度
     * @param int $height 裁剪高度
     * @return $this
     */
    public function crop($x, $y, $width, $height)
    {
        $image = $this->requireImage();
        $this->positive($width, '裁剪宽度');
        $this->positive($height, '裁剪高度');
        if ($x < 0 || $y < 0 || $x + $width > $image->getImageWidth() || $y + $height > $image->getImageHeight()) {
            throw new InvalidArgumentException('裁剪区域超出图片范围');
        }
        $image->cropImage((int) $width, (int) $height, (int) $x, (int) $y);
        $image->setImagePage(0, 0, 0, 0);
        return $this;
    }

    /**
     * 保存图片到指定路径。
     * @param string $file 图片文件路径，根据扩展名设置图片格式
     * @return string 保存后的图片文件路径
     */
    public function save($file)
    {
        if (!is_string($file) || $file === '') {
            throw new InvalidArgumentException('保存路径不能为空');
        }
        $image = clone $this->requireImage();
        $format = pathinfo($file, PATHINFO_EXTENSION);
        if ($format !== '') {
            $image->setImageFormat($format);
        }
        if (!$image->writeImage($file)) {
            throw new RuntimeException('图片保存失败');
        }
        return $file;
    }

    /**
     * 获取图片资源句柄。
     * @return Imagick 图片资源句柄
     */
    public function getImageResource()
    {
        return $this->requireImage();
    }

    /**
     * 获取图片二进制内容。
     * @return string 图片二进制内容
     */
    public function uploadBlob()
    {
        return $this->requireImage()->getImageBlob();
    }

    /**
     * 获取图片的可读流，流指针位于开头。
     * @return resource|false 可读流资源，创建失败时返回 false
     */
    public function toStream()
    {
        $blob = $this->uploadBlob();
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            return false;
        }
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

    private function requireImage(): Imagick
    {
        if ($this->image === null) {
            throw new RuntimeException('请先加载或创建图片');
        }
        return $this->image;
    }

    private function positive($value, string $name): void
    {
        if (!is_numeric($value) || $value <= 0) {
            throw new InvalidArgumentException($name . '必须为正数');
        }
    }

    private function pixel($color): ImagickPixel
    {
        if ($color instanceof ImagickPixel) {
            return clone $color;
        }
        if (is_int($color) && $color >= 0 && $color <= 0xffffff) {
            $color = sprintf('#%06x', $color);
        } elseif (is_array($color)) {
            if (count($color) !== 3 || !isset($color[0], $color[1], $color[2])) {
                throw new InvalidArgumentException('RGB 颜色必须包含三个分量');
            }
            foreach ($color as $component) {
                if (!is_int($component) || $component < 0 || $component > 255) {
                    throw new InvalidArgumentException('RGB 颜色分量必须为 0 到 255 的整数');
                }
            }
            $color = sprintf('rgb(%d,%d,%d)', $color[0], $color[1], $color[2]);
        }
        if (!is_string($color) || $color === '') {
            throw new InvalidArgumentException('无效的颜色');
        }
        return new ImagickPixel($color);
    }

    private function textDraw($size, $color, $fontFile): ImagickDraw
    {
        $this->positive($size, '字体大小');
        if (!is_string($fontFile) || !is_file($fontFile) || !is_readable($fontFile)) {
            throw new InvalidArgumentException('字体文件不存在或不可读取');
        }
        $draw = new ImagickDraw();
        $draw->setFont($fontFile);
        $draw->setFontSize($size);
        $draw->setFillColor($this->pixel($color));
        return $draw;
    }

    private function lineHeight(Imagick $image, ImagickDraw $draw, array $options): float
    {
        $height = $options['line_height'] ?? $image->queryFontMetrics($draw, 'Ag')['textHeight'];
        $this->positive($height, '行高');
        return (float) $height;
    }

    private function wrapLines(Imagick $image, ImagickDraw $draw, string $text, $width): array
    {
        $lines = [];
        $paragraphs = preg_split('/\r\n|\r|\n/u', $text);
        if ($paragraphs === false) {
            throw new InvalidArgumentException('文本必须是有效的 UTF-8');
        }
        foreach ($paragraphs as $paragraph) {
            $line = '';
            $characters = preg_split('//u', $paragraph, -1, PREG_SPLIT_NO_EMPTY);
            if ($characters === false) {
                throw new InvalidArgumentException('文本必须是有效的 UTF-8');
            }
            foreach ($characters as $character) {
                $candidate = $line . $character;
                if ($line !== '' && $image->queryFontMetrics($draw, $candidate)['textWidth'] > $width) {
                    $lines[] = $line;
                    $line = $character;
                } else {
                    $line = $candidate;
                }
            }
            $lines[] = $line;
        }
        return $lines;
    }

    private function ellipsize(Imagick $image, ImagickDraw $draw, string $line, $width): string
    {
        $suffix = '…';
        if ($image->queryFontMetrics($draw, $suffix)['textWidth'] > $width) {
            return '';
        }
        while ($line !== '' && $image->queryFontMetrics($draw, $line . $suffix)['textWidth'] > $width) {
            $line = mb_substr($line, 0, -1, 'UTF-8');
        }
        return $line . $suffix;
    }

    private function drawLines(Imagick $image, ImagickDraw $draw, array $lines, $x, $y, float $lineHeight): void
    {
        $metrics = $image->queryFontMetrics($draw, 'Ag');
        $baseline = $y + $metrics['ascender'];
        foreach ($lines as $index => $line) {
            if ($line !== '') {
                $image->annotateImage($draw, $x, $baseline + $index * $lineHeight, 0, $line);
            }
        }
    }
}
