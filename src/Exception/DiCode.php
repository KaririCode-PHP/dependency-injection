<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

/**
 * The error codes of kariricode/dependency-injection: block 3100–3169 of
 * the ecosystem registry under the prefix DI, so a log line that starts
 * with `[DI_3110]` names this package and one failure. The layout follows
 * the failure kinds:
 *
 *     3100–3109  registration ............ BindingException             (Configuration)
 *     3110–3119  resolution .............. NotFoundException            (NotFound: 3110, 3114)
 *                                          ContainerException           (ContainerFailure: the rest)
 *     3120–3129  scope lifecycle ......... ScopeException               (ContainerFailure: 3120, 3121)
 *                                          CaptiveDependencyException   (ContainerFailure: 3122)
 *     3130–3139  compilation ............. CompilationException         (Configuration)
 *     3140–3149  reserved
 *     3150–3159  circular dependencies ... CircularDependencyException  (ContainerFailure)
 *     3160–3169  attribute discovery ..... AttributeException           (Configuration)
 *
 * Preconditions: a code is stable API (registry rule 4). A case is never
 * renumbered and a retired value is never reused.
 *
 * Thread-safety: enum cases are immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Exception\DiCode;
 *
 * $code = DiCode::from(3110);
 *
 * assert($code === DiCode::ServiceNotFound);
 * assert(DiCode::prefix() . '_' . $code->value === 'DI_3110');
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; kariricode/exception ErrorCode
 * and CODE-BLOCKS.md; ADR-009.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @since 4.0.0
 *
 * @api
 */
enum DiCode: int implements ErrorCode
{
    case DuplicateBinding = 3100;
    case InvalidConcrete = 3101;
    case FrozenContainer = 3102;
    case InterfaceWithoutConcrete = 3103;
    case IncompleteContextualBinding = 3104;
    case InvalidScope = 3105;
    case InvalidDecorator = 3106;
    case NotBound = 3107;
    case ServiceNotFound = 3110;
    case ParameterNotResolvable = 3111;
    case ResolutionFailed = 3112;
    case FactoryError = 3113;
    case NotInstantiable = 3114;
    case DependencyNotFound = 3115;
    case ScopeNotActive = 3120;
    case ScopeAlreadyActive = 3121;
    case CaptiveDependency = 3122;
    case CompilationWriteFailed = 3130;
    case InvalidCompiledClassName = 3131;
    case UncompilableService = 3132;
    case InvalidGeneratedCode = 3133;
    case IncompleteGraph = 3134;
    case CircularDependency = 3150;
    case ConflictingLifecycle = 3160;
    case AttributedClassNotFound = 3161;
    case MissingLifecycle = 3162;
    case UnnamedMetadata = 3163;
    case IncompleteDiscovery = 3164;

    #[\Override]
    public static function prefix(): string
    {
        return 'DI';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(3100, 3169);
    }
}
