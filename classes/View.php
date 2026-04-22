<?php

declare(strict_types=1);

class View
{
    public function __construct(private readonly string $templatePath)
    {
    }

    public function render(string $template, array $data = []): void
    {
        $templateFile = $this->templatePath . '/' . $template . '.php';

        if (!is_file($templateFile)) {
            throw new RuntimeException('Template not found: ' . $template);
        }

        extract($data, EXTR_SKIP);
        require $this->templatePath . '/layout.php';
    }
}
