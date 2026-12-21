<?php

declare(strict_types=1);

namespace App\Http\Requests;

class PatientUpdateVideoRequest extends RegistryRequest
{
    protected function prepareForValidation(): void
    {
        // 编辑时未选择的 CT 和影像状态会从详情以空字符串回传。
        foreach ($this->defaults() as $field => $default) {
            if ($default !== '' && $this->input($field) === '') {
                $this->merge([$field => $default]);
            }
        }
        parent::prepareForValidation();
    }

    /**
     * @return array<string,mixed>
     */
    protected function defaults(): array
    {
        return [
            'sinus'          => 0,
            'ct'             => 0,
            'ctcalc'         => 0,
            'cemrilength'    => 0,
            'cemriwidth'     => 0,
            'cemrithick'     => 0,
            't2flairlength'  => 0,
            't2flairwidth'   => 0,
            't2flairthick'   => 0,
            'lesionposition' => 0,
            'lesionpart'     => '',
            'lesioncount'    => '',
            'sequence'       => 0,
            'videoday'       => null,
            'videostatus'    => 0,
            'patientid'      => 0,
            'vtype'          => '',
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function rules(): array
    {
        $dimension = ['bail', 'numeric', 'integer', 'between:0,65535'];
        $option    = ['bail', 'numeric', 'integer', 'between:0,255'];

        return [
            'sinus'          => $option,
            'ct'             => $option,
            'ctcalc'         => $option,
            'cemrilength'    => $dimension,
            'cemriwidth'     => $dimension,
            'cemrithick'     => $dimension,
            't2flairlength'  => $dimension,
            't2flairwidth'   => $dimension,
            't2flairthick'   => $dimension,
            'lesionposition' => $option,
            'lesionpart'     => ['string', 'max:255'],
            'lesioncount'    => ['string', 'max:32'],
            'sequence'       => $option,
            'videoday'       => ['nullable', 'date_format:Y-m-d'],
            'videostatus'    => ['bail', 'numeric', 'integer', 'between:0,4294967295'],
            'patientid'      => ['integer'],
            'vtype'          => ['string'],
        ];
    }

    /**
     * @return array<string,string>
     */
    public function attributes(): array
    {
        return [
            'cemrilength'    => 'T1+C 长度', 'cemriwidth' => 'T1+C 宽度', 'cemrithick' => 'T1+C 厚度',
            't2flairlength'  => 'T2/flair 长度', 't2flairwidth' => 'T2/flair 宽度', 't2flairthick' => 'T2/flair 厚度',
            'sinus'          => '累及窦', 'ct' => '是否做过 CT', 'ctcalc' => 'CT 是否钙化',
            'lesionposition' => '病灶侧别', 'lesionpart' => '病灶部位', 'lesioncount' => '病灶数量',
            'sequence'       => '序列符合要求', 'videostatus' => '本次检查', 'patientid' => '患者编号', 'vtype' => '检查类型',
        ];
    }

    /**
     * @return array<string,string>
     */
    public function messages(): array
    {
        return [
            'integer'              => ':attribute必须是整数。',
            'numeric'              => ':attribute必须是数字。',
            'between.numeric'      => ':attribute必须在 :min 至 :max 之间。',
            'videoday.date_format' => '影像日期必须是有效的年月日（YYYY-MM-DD）。',
            'string'               => ':attribute格式有误。',
            'max.string'           => ':attribute不能超过 :max 个字符。',
        ];
    }
}
