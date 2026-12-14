<?php

namespace App\Transformers\Common;

use App\Transformers\Transformer;
use App\Models\Master\BannerImage;
use App\Models\Admin\BannerImageModel;

class BannerImageTransformer extends Transformer {
	/**
	 * Resources that can be included if requested.
	 *
	 * @var array
	 */
	protected array $availableIncludes = [

	];

	/**
	 * A Fractal transformer.
	 *
	 * @return array
	 */
	public function transform($bannerImage) {
		if ($bannerImage instanceof BannerImageModel) {
			return [
				'active'        => $bannerImage->active,
				'preview_image' => $bannerImage->previewimage_url,
				'module'        => $bannerImage->appModule ? [
					'name'           => $bannerImage->appModule->name,
					'transport_type' => $bannerImage->appModule->transport_type,
					'service_type'   => $bannerImage->appModule->service_type,
				] : null,
			];
		}

		return [
			'image'     => $bannerImage->image,
			'image_url' => $bannerImage->image_url ?? null,
			'active'    => $bannerImage->active,
		];
	}

}
