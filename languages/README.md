# Файлы переводов

Эта папка содержит файлы переводов для плагина VPWC Attribute Display Settings.

## Файлы

- `vpwc-attributes.pot` - шаблон переводов (Template file)
- `vpwc-attributes-ru_RU.po` - русский перевод (Russian translation)
- `vpwc-attributes-ru_RU.mo` - скомпилированный русский перевод (compiled binary)

## Компиляция переводов

Для компиляции `.po` файла в `.mo` файл используйте утилиту `msgfmt`:

```bash
msgfmt -o vpwc-attributes-ru_RU.mo vpwc-attributes-ru_RU.po
```

Или используйте инструменты типа Poedit, который автоматически создает `.mo` файлы при сохранении.

## Добавление новых переводов

1. Скопируйте файл `vpwc-attributes.pot` в новый файл с нужной локалью (например, `vpwc-attributes-en_US.po`)
2. Откройте файл в Poedit или другом редакторе переводов
3. Заполните переводы
4. Сохраните файл (Poedit автоматически создаст `.mo` файл)

## Формат имени файлов

Формат имени файла: `vpwc-attributes-{locale}.po` и `vpwc-attributes-{locale}.mo`

Где `{locale}` - это локаль WordPress, например:

- `ru_RU` - русский (Россия)
- `en_US` - английский (США)
- `uk` - украинский
- и т.д.
