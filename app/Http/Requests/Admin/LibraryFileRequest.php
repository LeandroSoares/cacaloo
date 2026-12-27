<?php

namespace App\Http\Requests\Admin;

use App\Models\LibraryTag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

class LibraryFileRequest extends FormRequest
{
    public const ALLOWED_FILE_MIMES = 'pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,rtf,odt,ods,odp,jpg,jpeg,png,webp,gif';

    public const ALLOWED_COVER_MIMES = 'jpg,jpeg,png,webp,gif';

    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        return $user->can('library.manage') || $user->hasRole(['admin', 'sysadmin']);
    }

    public function rules(): array
    {
        $isCreating = $this->isMethod('POST');

        return [
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:3000'],
            'tags' => ['required', 'array', 'min:1', 'max:8'],
            'tags.*' => [
                'required',
                'string',
                'min:2',
                'max:'.LibraryTag::MAX_NAME_LENGTH,
                'regex:'.LibraryTag::NAME_REGEX,
            ],
            'file' => [
                $isCreating ? 'required' : 'nullable',
                'file',
                'max:20480',
                'mimes:'.self::ALLOWED_FILE_MIMES,
            ],
            'cover' => [
                'nullable',
                'image',
                'mimes:'.self::ALLOWED_COVER_MIMES,
                'max:5120',
            ],
            'is_active' => ['boolean'],
            'remove_cover' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        $rawMainFile = $this->allFiles()['file'] ?? null;
        $rawCoverFile = $this->allFiles()['cover'] ?? null;

        return [
            'title.required' => 'Por favor, informe o título do arquivo.',
            'title.max' => 'O título está muito longo (máximo de 160 caracteres).',
            'description.max' => 'A descrição está muito longa (máximo de 3000 caracteres).',
            'tags.required' => 'Selecione pelo menos uma Tag/Categoria na lista ou digite uma nova tag antes de salvar.',
            'tags.min' => 'Selecione pelo menos uma Tag/Categoria na lista ou digite uma nova tag antes de salvar.',
            'tags.max' => 'Você selecionou mais de 8 tags. Deixe no máximo 8 tags marcadas para este arquivo.',
            'tags.*.min' => 'Cada tag precisa ter pelo menos 2 letras.',
            'tags.*.max' => 'Cada tag pode ter no máximo '.LibraryTag::MAX_NAME_LENGTH.' caracteres (não cole textos longos ou descrições no campo de tag).',
            'tags.*.regex' => 'A tag contém símbolos ou pontuação não permitidos. Use apenas letras, números, espaços ou hífen.',
            'file.required' => 'Por favor, selecione o arquivo principal no seu computador antes de clicar em salvar.',
            'file.file' => 'O arquivo enviado não pôde ser lido corretamente. Escolha o arquivo novamente no seu computador.',
            'file.uploaded' => $this->resolveUploadErrorMessage($rawMainFile, 'arquivo principal', '20 MB'),
            'file.max' => 'O arquivo principal é maior que o limite permitido de 20 MB. Escolha um arquivo menor ou comprima o documento.',
            'file.mimes' => 'Formato de arquivo não permitido. Envie um documento compatível (PDF, Word, Excel, PowerPoint, TXT, CSV) ou uma imagem (JPG, PNG, WEBP, GIF).',
            'cover.file' => 'A imagem de capa não pôde ser lida corretamente. Escolha a imagem novamente.',
            'cover.uploaded' => $this->resolveUploadErrorMessage($rawCoverFile, 'imagem de capa', '5 MB'),
            'cover.image' => 'O arquivo escolhido para a capa precisa ser uma imagem (JPG, PNG, WEBP ou GIF).',
            'cover.mimes' => 'A imagem de capa precisa estar no formato JPG, PNG, WEBP ou GIF.',
            'cover.max' => 'A imagem de capa é maior que o limite permitido de 5 MB. Escolha uma imagem mais leve.',
        ];
    }

    protected function resolveUploadErrorMessage(mixed $file, string $label, string $maxSizeLabel): string
    {
        if ($file instanceof UploadedFile && ! $file->isValid()) {
            $errorCode = $file->getError();

            if ($errorCode === UPLOAD_ERR_CANT_WRITE) {
                Log::critical("Falha de upload PHP (UPLOAD_ERR_CANT_WRITE - disco cheio) ao receber {$label}.", [
                    'original_name' => $file->getClientOriginalName(),
                ]);

                return "Não foi possível salvar o {$label} porque o disco do servidor está cheio (sem espaço livre). Por favor, avise o suporte técnico para liberar espaço no servidor.";
            }

            if ($errorCode === UPLOAD_ERR_NO_TMP_DIR) {
                Log::critical("Falha de upload PHP (UPLOAD_ERR_NO_TMP_DIR) ao receber {$label}.");

                return "Erro interno no servidor ao receber o {$label} (pasta temporária indisponível). Por favor, avise o suporte técnico.";
            }

            if (in_array($errorCode, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                return "O {$label} enviado ultrapassa o tamanho máximo permitido pelo servidor (limite de {$maxSizeLabel}). Por favor, escolha um arquivo menor.";
            }

            if ($errorCode === UPLOAD_ERR_PARTIAL) {
                return "O envio do {$label} foi interrompido antes de terminar (possível oscilação na internet). Por favor, tente enviar novamente.";
            }

            if ($errorCode === UPLOAD_ERR_EXTENSION) {
                return "O envio do {$label} foi bloqueado por uma proteção do servidor. Tente outro formato ou avise o suporte técnico.";
            }
        }

        return "Não foi possível concluir o envio do {$label}. Isso pode acontecer se o arquivo passar de {$maxSizeLabel}, se a internet oscilar durante o envio ou se o disco do servidor estiver cheio. Tente novamente ou avise o suporte técnico.";
    }

    protected function prepareForValidation(): void
    {
        $rawTags = $this->input('tags', []);
        if (is_string($rawTags)) {
            $rawTags = explode(',', $rawTags);
        }

        $customTags = $this->input('custom_tags', '');
        if (is_string($customTags) && trim($customTags) !== '') {
            $rawTags = array_merge((array) $rawTags, explode(',', $customTags));
        }

        $normalizedTags = array_values(array_unique(array_filter(
            array_map(fn ($tag) => preg_replace('/\s+/u', ' ', trim((string) $tag)) ?? '', (array) $rawTags),
            fn ($tag) => $tag !== ''
        )));

        $this->merge([
            'tags' => $normalizedTags,
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : true,
            'remove_cover' => $this->boolean('remove_cover'),
        ]);
    }
}
