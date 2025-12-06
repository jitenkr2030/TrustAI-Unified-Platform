Gem::Specification.new do |spec|
  spec.name          = "trustai_sdk"
  spec.version       = "2.0.0"
  spec.authors       = ["MiniMax Agent"]
  spec.email         = ["support@trustai.com"]
  spec.summary       = "TrustAI Multi-Industry SDK for Ruby"
  spec.description   = "Provides unified client interface for all supported industries including healthcare, financial, legal, government, and research."
  spec.homepage      = "https://github.com/trustai/trustai-ruby-sdk"
  spec.license       = "MIT"

  spec.files         = `git ls-files -z`.split("\x0").reject do |f|
    f.match(%r{^(test|spec|features)/})
  end
  spec.bindir        = "exe"
  spec.executables   = spec.files.grep(%r{^exe/}) { |f| File.basename(f) }
  spec.require_paths = ["lib"]

  spec.add_dependency "faraday", "~> 2.7"
  spec.add_dependency "json", "~> 2.6"
  spec.add_dependency "concurrent-ruby", "~> 1.2"

  spec.add_development_dependency "bundler", "~> 2.3"
  spec.add_development_dependency "rake", "~> 13.0"
end