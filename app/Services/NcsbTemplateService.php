<?php

namespace App\Services;

use App\DataObjects\TemplateDefinition;
use App\Enums\AuditCategory;
use App\Enums\Domain;
use App\Models\NcsbElement;
use App\Models\NcsbTemplate;
use App\Models\SectorConstruct;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Adds new NCSB toolkit versions and chooses the one new assessments use (DECISIONS D-70, D-71).
 */
class NcsbTemplateService
{
    public const Disk = 'local';

    public function __construct(
        private NcsbTemplateReader $reader,
        private AuditService $audit,
    ) {}

    /**
     * Store a blank toolkit as a new template version and make it current.
     */
    public function register(UploadedFile $file, string $version, User $uploader): NcsbTemplate
    {
        $definition = $this->reader->read($file->getRealPath());
        $storedPath = $file->store('templates', self::Disk);

        if ($storedPath === false) {
            throw new RuntimeException('The template workbook could not be stored.');
        }

        try {
            return DB::transaction(function () use ($file, $version, $uploader, $definition, $storedPath): NcsbTemplate {
                // Serialises uploads, so two templates never hand out the same new element code.
                NcsbTemplate::query()->lockForUpdate()->get(['id']);

                $template = NcsbTemplate::query()->create([
                    'version' => $version,
                    'original_filename' => $file->getClientOriginalName(),
                    'stored_path' => $storedPath,
                    'file_hash' => hash_file('sha256', $file->getRealPath()),
                    'layout' => $definition->layout,
                    'element_count' => count($definition->elements),
                    'question_count' => $definition->questionCount(),
                    'uploaded_by' => $uploader->id,
                ]);
                $template->elements()->createMany($this->withCodes($definition));
                $this->setCurrent($template);

                $this->audit->log('template.uploaded', AuditCategory::Compliance, $template, [
                    'version' => $version,
                    'filename' => $template->original_filename,
                    'elements' => $template->element_count,
                    'questions' => $template->question_count,
                ], $uploader);

                return $template;
            });
        } catch (Throwable $exception) {
            Storage::disk(self::Disk)->delete($storedPath);

            throw $exception;
        }
    }

    public function makeCurrent(NcsbTemplate $template, User $actor): void
    {
        DB::transaction(function () use ($template, $actor): void {
            $previous = NcsbTemplate::query()->lockForUpdate()->where('is_current', true)->value('version');

            if ($previous === $template->version) {
                return;
            }

            $this->setCurrent($template);

            $this->audit->log('template.made_current', AuditCategory::Compliance, $template, [
                'from' => $previous,
                'to' => $template->version,
            ], $actor);
        });
    }

    private function setCurrent(NcsbTemplate $template): void
    {
        NcsbTemplate::query()->whereKeyNot($template->id)->update(['is_current' => false]);
        $template->forceFill(['is_current' => true])->save();
    }

    /**
     * The toolkit has no element codes (D-11). An element known by the same domain and name keeps its code, so its
     * history and sector settings carry over; a new one gets the next number never used in its domain.
     *
     * @return list<array<string, mixed>>
     */
    private function withCodes(TemplateDefinition $definition): array
    {
        $keyFor = fn (string $domain, string $name): string => $domain.'|'.Str::lower($name);

        $knownCodes = NcsbElement::query()->orderBy('ncsb_template_id')->get(['code', 'domain', 'name'])
            ->mapWithKeys(fn (NcsbElement $element): array => [$keyFor($element->domain->value, $element->name) => $element->code]);

        $highestNumbers = NcsbElement::query()->distinct()->pluck('code')
            ->concat(SectorConstruct::query()->distinct()->pluck('code'))
            ->reduce(function (array $highest, string $code): array {
                if (preg_match('/^([A-Z]{2})-(\d{1,6})$/i', $code, $match) === 1) {
                    $prefix = Str::upper($match[1]);
                    $highest[$prefix] = max($highest[$prefix] ?? 0, (int) $match[2]);
                }

                return $highest;
            }, []);

        $elements = [];
        foreach ($definition->elements as $element) {
            $domain = Domain::from($element['domain']);
            $code = $knownCodes[$keyFor($element['domain'], $element['name'])] ?? null;

            if ($code === null) {
                $prefix = $domain->elementCodePrefix();
                $highestNumbers[$prefix] = ($highestNumbers[$prefix] ?? 0) + 1;
                $code = sprintf('%s-%02d', $prefix, $highestNumbers[$prefix]);
            }

            $elements[] = [...$element, 'code' => $code, 'domain_risk_weight' => $domain->riskWeight()];
        }

        return $elements;
    }
}
